<?php

use App\Http\Controllers\Api\KantinController;
use Illuminate\Support\Facades\Route;

// ============================================================
// Tambahkan routes ini di routes/api.php
// ============================================================

// Endpoint untuk ESP32
Route::post('/tap', [KantinController::class, 'tap']);

// Endpoint untuk web dashboard (polling)
Route::get('/status', [KantinController::class, 'status']);
Route::get('/transactions', [KantinController::class, 'transactions']);

// Endpoint Top Up Midtrans
Route::post('/topup/create', [KantinController::class, 'createTopup']);
Route::post('/topup/webhook', [KantinController::class, 'webhook']);

// ============================================================
// Tambahkan ini di config/kantin.php (buat file baru)
// ============================================================

// return [
//     'api_key' => env('RFID_API_KEY', 'rfid-kantin-secret'),
// ];

// ============================================================
// Di .env tambahkan:
// ============================================================

// RFID_API_KEY=rfid-kantin-secret
// MIDTRANS_SERVER_KEY=SB-Mid-server-xxxx
// MIDTRANS_IS_PRODUCTION=false

// ============================================================
// Install Midtrans SDK:
// composer require midtrans/midtrans-php
// ============================================================