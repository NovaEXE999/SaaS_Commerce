<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Webhook de n8n
    |--------------------------------------------------------------------------
    |
    | URL del webhook que recibe los eventos de la plataforma (recordatorios
    | de citas por WhatsApp, avisos de transferencias, etc.).
    |
    | Mientras apunte al placeholder, el job SendN8nWebhook solo registra el
    | envío en el log y no sale ninguna petición: así se puede desarrollar sin
    | depender de que n8n esté encendido.
    |
    | Se lee desde config y no desde env() dentro del job a propósito: con
    | `php artisan config:cache` activo, env() devuelve null fuera de los
    | archivos de configuración y el job dejaría de enviar en producción.
    |
    */

    'webhook_url' => env('N8N_WEBHOOK_URL', 'https://n8n.tu-dominio.com/webhook/test-url'),

    /*
    | Segundos máximos de espera por respuesta de n8n. Si el flujo está caído,
    | el job no debe quedarse colgado bloqueando la cola.
    */
    'timeout' => (int) env('N8N_WEBHOOK_TIMEOUT', 5),

    /*
    |--------------------------------------------------------------------------
    | Firma e idempotencia
    |--------------------------------------------------------------------------
    |
    | Cada petición lleva:
    |   X-N8N-Signature: sha256=<HMAC-SHA256(timestamp + "." + body, secret)>
    |   X-N8N-Timestamp: segundos Unix usados en la firma
    |   X-N8N-Delivery:  clave única del envío (idempotencia)
    |   X-N8N-Event:     nombre del evento
    |
    | En n8n se debe recalcular el HMAC con el cuerpo crudo y rechazar la
    | petición si el timestamp es demasiado antiguo. Si no se configura
    | N8N_WEBHOOK_SECRET se usa APP_KEY como respaldo, nunca se envía sin
    | firma.
    */
    'secret' => env('N8N_WEBHOOK_SECRET'),

    'signature_header' => 'X-N8N-Signature',

    'timestamp_header' => 'X-N8N-Timestamp',

    'idempotency_header' => 'X-N8N-Delivery',

    'event_header' => 'X-N8N-Event',

    /*
    | Reintentos ante caídas temporales (timeouts, 5xx, 429). Los errores
    | 4xx definitivos no se reintentan: n8n rechazó el payload.
    */
    'retry_times' => (int) env('N8N_WEBHOOK_TRIES', 5),

    /*
    | Segundos de espera antes de cada reintento. Laravel usa el valor de la
    | posición correspondiente al número de intento.
    */
    'retry_backoff' => [10, 30, 60, 120],

];
