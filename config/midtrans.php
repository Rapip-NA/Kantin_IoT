<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Midtrans Configuration
    |--------------------------------------------------------------------------
    | Konfigurasi Midtrans untuk fitur Top Up saldo.
    | Set di .env:
    |   MIDTRANS_SERVER_KEY=SB-Mid-server-xxxx
    |   MIDTRANS_IS_PRODUCTION=false
    */
    'server_key'    => env('MIDTRANS_SERVER_KEY', ''),
    'client_key'    => env('MIDTRANS_CLIENT_KEY', ''),
    'is_production' => env('MIDTRANS_IS_PRODUCTION', false),
];
