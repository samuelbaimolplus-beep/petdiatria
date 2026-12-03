<?php

return [
    // Esta integración usa exclusivamente dinero ficticio de PayPal Sandbox.
    'enabled' => env('PAYPAL_ENABLED', false),
    'client_id' => env('PAYPAL_CLIENT_ID'),
    'secret' => env('PAYPAL_CLIENT_SECRET'),
    'webhook_id' => env('PAYPAL_WEBHOOK_ID'),

    // Tasa de demostración explícita: bolivianos por un dólar de prueba.
    // Nunca se obtiene una tasa real ni se interpreta Bs como USD.
    'bob_per_usd' => env('PAYPAL_BOB_PER_USD'),
];
