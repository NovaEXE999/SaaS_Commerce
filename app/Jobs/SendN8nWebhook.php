<?php

namespace App\Jobs;

use App\Models\WebhookDelivery;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/**
 * Envía de forma asíncrona los Webhooks hacia n8n.
 *
 * **Cómo usarlo**
 * 1. Configura la variable de entorno en tu ``.env``:
 *    ``N8N_WEBHOOK_URL="https://tu-n8n.com/webhook/endpoint"``
 *    ``N8N_WEBHOOK_SECRET="una-clave-larga-y-aleatoria"``
 * 2. En el controlador (por ejemplo, ``AppointmentController``) llama:
 *    ``\App\Jobs\SendN8nWebhook::dispatch('nombre_evento', $payload);``
 * 3. El job leerá la URL de ``config/n8n.php`` y enviará un POST JSON con:
 *    ```json
 *    {
 *      "event": "nombre_evento",
 *      "data": { "key": "value" },
 *      "timestamp": "2024-01-01T12:00:00Z"
 *    }
 *    ```
 *    Además del cuerpo, cada petición incluye:
 *      - ``X-N8N-Signature``: HMAC-SHA256 de ``timestamp.body``.
 *      - ``X-N8N-Timestamp``: segundos Unix usados para firmar.
 *      - ``X-N8N-Delivery``: clave idempotente del envío.
 *      - ``X-N8N-Event``: nombre del evento.
 * 4. En desarrollo, si la URL sigue el placeholder ``tu-dominio.com``
 *    solo se hará un ``Log::info`` simulando el envío.
 * 5. Los timeouts, 5xx y 429 se reintentan con backoff exponencial. Los
 *    4xx definitivos se registran como fallidos sin reintentar.
 */
class SendN8nWebhook implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /** Evento que dispara el webhook. */
    public string $event;

    /** @var array<string, mixed> Datos que se enviarán. */
    public array $payload;

    /**
     * Clave estable durante toda la vida del job (incluidos los reintentos).
     * Es la clave de idempotencia que recibe n8n y la que identifica la fila
     * en ``webhook_deliveries``.
     */
    public string $idempotencyKey;

    public int $tries;

    /**
     * @param  string  $event  Nombre descriptivo del evento (ej: 'appointment_created').
     * @param  array<string, mixed>  $payload  Información que será enviada a n8n.
     * @param  string|null  $idempotencyKey  Clave explícita para deduplicar; por defecto se genera una UUID.
     */
    public function __construct(string $event, array $payload, ?string $idempotencyKey = null)
    {
        $this->event = $event;
        $this->payload = $payload;
        $this->idempotencyKey = $idempotencyKey ?: (string) Str::uuid();
        $this->tries = max(1, (int) config('n8n.retry_times', 5));
    }

    /**
     * Segundos de espera entre reintentos.
     *
     * @return list<int>
     */
    public function backoff(): array
    {
        return array_map('intval', (array) config('n8n.retry_backoff', [10, 30, 60, 120]));
    }

    public function handle(): void
    {
        // Se lee desde config y no con env(): con config:cache activo,
        // env() devuelve null y el job dejaría de enviar en producción.
        $webhookUrl = (string) config('n8n.webhook_url');

        // Si la URL sigue apuntando al placeholder, solo simulamos con un log.
        if ($webhookUrl === '' || str_contains($webhookUrl, 'tu-dominio.com')) {
            Log::info("[SendN8nWebhook] Simulación de envío a n8n (evento: {$this->event})", $this->payload);

            return;
        }

        $delivery = $this->delivery();

        if ($delivery->status === WebhookDelivery::STATUS_SUCCEEDED) {
            Log::info("[SendN8nWebhook] Entrega ya confirmada, se omite (evento: {$this->event}, delivery: {$this->idempotencyKey})");

            return;
        }

        $timestamp = (string) now()->getTimestamp();
        $body = json_encode([
            'event' => $this->event,
            'data' => $this->payload,
            'timestamp' => now()->toIso8601String(),
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);

        $signature = hash_hmac('sha256', $timestamp.'.'.$body, $this->signingSecret());

        $delivery->attempts++;
        $delivery->last_attempt_at = now();
        $delivery->save();

        try {
            $response = Http::timeout((int) config('n8n.timeout', 5))
                ->acceptJson()
                ->withHeaders([
                    (string) config('n8n.signature_header', 'X-N8N-Signature') => 'sha256='.$signature,
                    (string) config('n8n.timestamp_header', 'X-N8N-Timestamp') => $timestamp,
                    (string) config('n8n.idempotency_header', 'X-N8N-Delivery') => $this->idempotencyKey,
                    (string) config('n8n.event_header', 'X-N8N-Event') => $this->event,
                ])
                ->withBody($body, 'application/json')
                ->post($webhookUrl);
        } catch (ConnectionException $e) {
            // Caída temporal o timeout: se relanza para que la cola reintente
            // con el mismo idempotency key.
            $this->markFailed($delivery, null, $e->getMessage());

            throw $e;
        }

        if ($response->successful()) {
            $delivery->forceFill([
                'status' => WebhookDelivery::STATUS_SUCCEEDED,
                'response_status' => $response->status(),
                'last_error' => null,
                'delivered_at' => now(),
            ])->save();

            Log::info("[SendN8nWebhook] Webhook enviado exitosamente a n8n (evento: {$this->event})");

            return;
        }

        $message = "[SendN8nWebhook] n8n respondió {$response->status()} (evento: {$this->event}): "
            .Str::limit($response->body(), 300);

        $this->markFailed($delivery, $response->status(), $message);

        // 4xx definitivo: n8n rechazó el payload, reintentar no lo arregla.
        if ($this->isPermanentFailure($response->status())) {
            Log::error($message);

            return;
        }

        // 5xx, 408, 425 o 429: caída temporal, se relanza para reintentar.
        throw new RuntimeException($message);
    }

    /**
     * Se ejecuta cuando la cola agota los reintentos.
     */
    public function failed(?Throwable $exception): void
    {
        WebhookDelivery::where('idempotency_key', $this->idempotencyKey)->update([
            'status' => WebhookDelivery::STATUS_FAILED,
            'last_error' => $exception?->getMessage(),
            'last_attempt_at' => now(),
        ]);

        Log::error("[SendN8nWebhook] Entrega agotó sus reintentos (evento: {$this->event}, delivery: {$this->idempotencyKey})", [
            'error' => $exception?->getMessage(),
        ]);
    }

    /**
     * Obtiene o crea la fila de entrega. La clave única evita duplicados si
     * dos workers procesan el mismo job a la vez.
     */
    private function delivery(): WebhookDelivery
    {
        try {
            return WebhookDelivery::firstOrCreate(
                ['idempotency_key' => $this->idempotencyKey],
                [
                    'event' => $this->event,
                    'payload' => $this->payload,
                    'status' => WebhookDelivery::STATUS_PENDING,
                ],
            );
        } catch (QueryException) {
            return WebhookDelivery::where('idempotency_key', $this->idempotencyKey)->firstOrFail();
        }
    }

    private function markFailed(WebhookDelivery $delivery, ?int $responseStatus, string $message): void
    {
        $delivery->forceFill([
            'status' => WebhookDelivery::STATUS_FAILED,
            'response_status' => $responseStatus,
            'last_error' => Str::limit($message, 1000),
            'last_attempt_at' => now(),
        ])->save();
    }

    private function isPermanentFailure(int $status): bool
    {
        return $status >= 400
            && $status < 500
            && ! in_array($status, [408, 425, 429], true);
    }

    /**
     * Secreto de firma. Si no se configuró uno explícito se usa APP_KEY:
     * nunca se envía un webhook sin firma.
     */
    private function signingSecret(): string
    {
        $secret = (string) config('n8n.secret');

        if ($secret === '') {
            $secret = (string) config('app.key');
        }

        if ($secret === '') {
            throw new RuntimeException('No hay N8N_WEBHOOK_SECRET ni APP_KEY para firmar el webhook.');
        }

        return $secret;
    }
}
