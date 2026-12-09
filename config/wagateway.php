<?php

$base = rtrim((string) env('WA_GATEWAY_BASE', 'https://agent.sidbm.net/webhook'), '/');

return [
    // Base URL n8n webhook (production path, bukan /webhook-test).
    'base' => $base,

    // Alias lama supaya kode/view yang belum sempat diubah tetap berjalan.
    'url' => $base,

    // Format: user:pass. Di-encode base64 sebagai Authorization: Basic.
    'key' => (string) env('WA_GATEWAY_API_KEY', ''),

    'timeout' => (int) env('WA_GATEWAY_TIMEOUT', 30),

    // Jeda sebelum retry create-instance saat n8n membalas 5xx/timeout.
    'retry_delay_ms' => (int) env('WA_GATEWAY_RETRY_DELAY_MS', 500),
];
