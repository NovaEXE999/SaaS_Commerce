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
    | Mientras apunte al placeholder, el job SendN8nWebhook solo registra
    | el envío en el log y no sale ninguna petición: así se puede desarrollar
    | sin depender de que n8n esté encendido.
    |
    | Se lee desde config y no desde env() dentro del job a propósito: con
    | `php artisan config:cache` activo, env() devuelve null fuera de los
    | archivos de configuración y el job dejaría de enviar en producción.
    |
    */

    'webhook_url' => env('N8N_WEBHOOK_URL', 'https://n8n.tu-dominio.com/webhook/test-url'),

    /*
    | Segundos máximos de espera por respuesta de n8n. Si el flujo está
    | caído, el job no debe quedarse colgado bloqueando la cola.
    */
    'timeout' => (int) env('N8N_WEBHOOK_TIMEOUT', 5),

];
