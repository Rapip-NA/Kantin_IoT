<?php

return [
    /*
    |--------------------------------------------------------------------------
    | RFID Kantin API Key
    |--------------------------------------------------------------------------
    | Kunci rahasia yang dikirim ESP32 di header X-API-Key setiap request.
    | Set di .env: RFID_API_KEY=rfid-kantin-secret
    */
    'api_key' => env('RFID_API_KEY', 'rfid-kantin-secret'),
];
