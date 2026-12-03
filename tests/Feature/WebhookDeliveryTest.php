<?php

use App\Jobs\SendN8nWebhook;
use App\Models\WebhookDelivery;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    config([
        'n8n.webhook_url' => 'https://n8n.test/webhook/events',
        'n8n.secret' => 'test-secret',
        'n8n.timeout' => 2,
        'n8n.retry_times' => 5,
    ]);
});

test('each webhook carries an HMAC signature and is recorded as delivered', function () {
    Http::fake(['*' => Http::response(['ok' => true], 200)]);

    $job = new SendN8nWebhook(
        'appointment_created',
        ['appointment_id' => 10, 'business_id' => 2],
        'delivery-success',
    );

    $job->handle();

    $delivery = WebhookDelivery::where('idempotency_key', 'delivery-success')->first();

    expect($delivery)->not->toBeNull()
        ->and($delivery->event)->toBe('appointment_created')
        ->and($delivery->status)->toBe(WebhookDelivery::STATUS_SUCCEEDED)
        ->and($delivery->attempts)->toBe(1)
        ->and($delivery->response_status)->toBe(200)
        ->and($delivery->delivered_at)->not->toBeNull();

    Http::assertSent(function (Request $request): bool {
        $timestamp = $request->header('X-N8N-Timestamp')[0] ?? '';

        $expected = 'sha256='.hash_hmac(
            'sha256',
            $timestamp.'.'.$request->body(),
            'test-secret',
        );

        $body = json_decode($request->body(), true);

        return $request->url() === 'https://n8n.test/webhook/events'
            && $request->method() === 'POST'
            && $request->header('X-N8N-Signature')[0] === $expected
            && $request->header('X-N8N-Delivery')[0] === 'delivery-success'
            && $request->header('X-N8N-Event')[0] === 'appointment_created'
            && data_get($body, 'event') === 'appointment_created'
            && data_get($body, 'data.appointment_id') === 10;
    });
});

test('a delivery that already succeeded is never sent twice', function () {
    Http::fake(['*' => Http::response('', 200)]);

    $job = new SendN8nWebhook('appointment_created', ['appointment_id' => 10], 'delivery-once');

    $job->handle();
    $job->handle();

    Http::assertSentCount(1);

    expect(WebhookDelivery::where('idempotency_key', 'delivery-once')->count())->toBe(1);
});

test('temporary failures are retried until the delivery succeeds', function () {
    Http::fakeSequence('*')
        ->push('unavailable', 503)
        ->push('', 200);

    $job = new SendN8nWebhook('appointment_created', ['appointment_id' => 10], 'delivery-retry');

    expect(fn () => $job->handle())->toThrow(RuntimeException::class);

    $delivery = WebhookDelivery::where('idempotency_key', 'delivery-retry')->firstOrFail();

    expect($delivery->status)->toBe(WebhookDelivery::STATUS_FAILED)
        ->and($delivery->attempts)->toBe(1)
        ->and($delivery->response_status)->toBe(503);

    $job->handle();

    $delivery->refresh();

    expect($delivery->status)->toBe(WebhookDelivery::STATUS_SUCCEEDED)
        ->and($delivery->attempts)->toBe(2)
        ->and($delivery->delivered_at)->not->toBeNull();

    expect($job->tries)->toBeGreaterThan(1)
        ->and($job->backoff())->not->toBeEmpty();
});

test('a definitive client error is recorded but not retried', function () {
    Http::fake(['*' => Http::response('invalid payload', 422)]);

    $job = new SendN8nWebhook('appointment_created', ['appointment_id' => 10], 'delivery-invalid');

    $job->handle();

    $delivery = WebhookDelivery::where('idempotency_key', 'delivery-invalid')->firstOrFail();

    expect($delivery->status)->toBe(WebhookDelivery::STATUS_FAILED)
        ->and($delivery->response_status)->toBe(422)
        ->and($delivery->attempts)->toBe(1);

    Http::assertSentCount(1);
});

test('the placeholder url only logs and creates no delivery', function () {
    config(['n8n.webhook_url' => 'https://n8n.tu-dominio.com/webhook/test']);

    Http::fake();

    (new SendN8nWebhook('appointment_created', ['appointment_id' => 10], 'delivery-placeholder'))->handle();

    Http::assertNothingSent();
    expect(WebhookDelivery::count())->toBe(0);
});
