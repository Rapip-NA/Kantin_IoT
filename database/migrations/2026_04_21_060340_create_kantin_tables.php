<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        // Tabel users (bisa pakai tabel users bawaan Laravel, tambah kolom ini)
        Schema::table('users', function (Blueprint $table) {
            $table->string('uid_rfid')->nullable()->unique()->after('email');
            $table->integer('saldo')->default(0)->after('uid_rfid');
            $table->string('kelas')->nullable()->after('saldo');
        });

        // Tabel transaksi (setiap tap kartu)
        Schema::create('transactions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->onDelete('cascade');
            $table->string('device_id')->default('kantin-01');
            $table->integer('jumlah'); // nominal debit
            $table->integer('saldo_sebelum');
            $table->integer('saldo_sesudah');
            $table->enum('status', ['success', 'failed'])->default('success');
            $table->string('keterangan')->nullable();
            $table->timestamps();
        });

        // Tabel top up via Midtrans
        Schema::create('topups', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->onDelete('cascade');
            $table->string('order_id')->unique(); // order ID Midtrans
            $table->integer('jumlah');
            $table->enum('status', ['pending', 'success', 'failed'])->default('pending');
            $table->string('payment_type')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->timestamps();
        });

        // Tabel tap log (raw log dari ESP32, sebelum diproses)
        Schema::create('tap_logs', function (Blueprint $table) {
            $table->id();
            $table->string('uid_rfid');
            $table->string('device_id');
            $table->enum('result', ['success', 'not_found', 'insufficient'])->default('not_found');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tap_logs');
        Schema::dropIfExists('topups');
        Schema::dropIfExists('transactions');
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['uid_rfid', 'saldo', 'kelas']);
        });
    }
};