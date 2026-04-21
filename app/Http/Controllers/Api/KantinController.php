<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Models\Transaction;
use App\Models\TapLog;
use App\Models\Topup;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class KantinController extends Controller
{
    // Biaya sekali tap (bisa dijadikan config atau per menu)
    const BIAYA_TAP = 5000;

    // ============================================================
    // POST /api/tap
    // Dipanggil ESP32 setiap kartu ditempel
    // ============================================================
    public function tap(Request $request)
    {
        // Validasi API Key dari header
        if ($request->header('X-API-Key') !== config('kantin.api_key')) {
            return response()->json(['success' => false, 'message' => 'Unauthorized'], 401);
        }

        $request->validate([
            'uid'       => 'required|string',
            'device_id' => 'required|string',
        ]);

        $uid      = strtoupper($request->uid);
        $deviceId = $request->device_id;

        // Cari user berdasarkan UID RFID, jika tidak ada, buat user simulasi
        $user = User::firstOrCreate(
            ['uid_rfid' => $uid],
            [
                'name'     => 'Siswa Simulasi (' . substr($uid, -4) . ')',
                'email'    => 'simulasi.' . uniqid() . '@example.com',
                'password' => bcrypt('password'),
                'saldo'    => 100000, // Beri saldo awal 100.000
                'kelas'    => 'Kelas Simulasi'
            ]
        );

        // Simulasi hitung pemotongan saldo (tapi tidak kita save ke DB user->saldo)
        $saldoSimulasiSisa = $user->saldo - self::BIAYA_TAP;

        // Log tap selalu success
        TapLog::create([
            'uid_rfid'  => $uid,
            'device_id' => $deviceId,
            'result'    => 'success',
        ]);

        // Buat record Transaksi agar terlihat di riwayat web
        Transaction::create([
            'user_id'       => $user->id,
            'device_id'     => $deviceId,
            'jumlah'        => self::BIAYA_TAP,
            'saldo_sebelum' => $user->saldo,
            'saldo_sesudah' => $saldoSimulasiSisa, 
            'status'        => 'success',
            'keterangan'    => 'Makan siang kantin (Simulasi)',
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Transaksi berhasil',
            'data'    => [
                'name'   => $user->name,
                'kelas'  => $user->kelas,
                'debit'  => self::BIAYA_TAP,
                'saldo'  => $saldoSimulasiSisa,
            ],
        ]);
    }

    // ============================================================
    // GET /api/status
    // Dipakai web UI untuk polling realtime (setiap 1 detik)
    // ============================================================
    public function status()
    {
        $lastTap = TapLog::with('user')
            ->orderBy('created_at', 'desc')
            ->first();

        $lastTransaction = Transaction::with('user')
            ->orderBy('created_at', 'desc')
            ->first();

        return response()->json([
            'last_tap'         => $lastTap,
            'last_transaction' => $lastTransaction,
            'total_hari_ini'   => Transaction::whereDate('created_at', today())->count(),
            'omzet_hari_ini'   => Transaction::whereDate('created_at', today())->sum('jumlah'),
        ]);
    }

    // ============================================================
    // GET /api/transactions
    // List riwayat transaksi untuk dashboard
    // ============================================================
    public function transactions(Request $request)
    {
        $transactions = Transaction::with('user')
            ->orderBy('created_at', 'desc')
            ->paginate(20);

        return response()->json($transactions);
    }

    // ============================================================
    // POST /api/topup/create
    // Buat order Midtrans untuk top up saldo
    // ============================================================
    public function createTopup(Request $request)
    {
        $request->validate([
            'user_id' => 'required|exists:users,id',
            'jumlah'  => 'required|integer|min:10000',
        ]);

        $user    = User::findOrFail($request->user_id);
        $orderId = 'TOPUP-' . $user->id . '-' . time();

        // Simpan dulu ke DB dengan status pending
        $topup = Topup::create([
            'user_id'  => $user->id,
            'order_id' => $orderId,
            'jumlah'   => $request->jumlah,
            'status'   => 'pending',
        ]);

        // Buat transaksi Midtrans Snap
        \Midtrans\Config::$serverKey    = config('midtrans.server_key');
        \Midtrans\Config::$isProduction = config('midtrans.is_production');
        \Midtrans\Config::$isSanitized  = true;
        \Midtrans\Config::$is3ds        = true;

        $params = [
            'transaction_details' => [
                'order_id'     => $orderId,
                'gross_amount' => $request->jumlah,
            ],
            'customer_details' => [
                'first_name' => $user->name,
                'email'      => $user->email,
            ],
            'item_details' => [
                [
                    'id'       => 'TOPUP',
                    'price'    => $request->jumlah,
                    'quantity' => 1,
                    'name'     => 'Top Up Saldo Kantin',
                ],
            ],
        ];

        $snapToken = \Midtrans\Snap::getSnapToken($params);

        return response()->json([
            'success'    => true,
            'snap_token' => $snapToken,
            'order_id'   => $orderId,
        ]);
    }

    // ============================================================
    // POST /api/topup/webhook
    // Midtrans akan hit endpoint ini setelah pembayaran
    // Tambahkan URL ini di dashboard Midtrans → Settings → Payment
    // ============================================================
    public function webhook(Request $request)
    {
        $serverKey  = config('midtrans.server_key');
        $orderId    = $request->order_id;
        $statusCode = $request->status_code;
        $grossAmt   = $request->gross_amount;

        // Verifikasi signature Midtrans
        $signatureKey = hash('sha512', $orderId . $statusCode . $grossAmt . $serverKey);
        if ($signatureKey !== $request->signature_key) {
            return response()->json(['message' => 'Invalid signature'], 403);
        }

        $topup = Topup::where('order_id', $orderId)->first();
        if (!$topup) {
            return response()->json(['message' => 'Order not found'], 404);
        }

        $transactionStatus = $request->transaction_status;
        $fraudStatus       = $request->fraud_status;

        // Cek status pembayaran
        if ($transactionStatus == 'capture' && $fraudStatus == 'accept') {
            $this->processTopupSuccess($topup, $request->payment_type);
        } elseif ($transactionStatus == 'settlement') {
            $this->processTopupSuccess($topup, $request->payment_type);
        } elseif (in_array($transactionStatus, ['cancel', 'deny', 'expire'])) {
            $topup->update(['status' => 'failed']);
        }

        return response()->json(['message' => 'OK']);
    }

    private function processTopupSuccess(Topup $topup, string $paymentType)
    {
        if ($topup->status === 'success') return; // hindari double credit

        DB::transaction(function () use ($topup, $paymentType) {
            $topup->update([
                'status'       => 'success',
                'payment_type' => $paymentType,
                'paid_at'      => now(),
            ]);

            $user = User::find($topup->user_id);
            $user->increment('saldo', $topup->jumlah);

            // Catat di transactions juga
            Transaction::create([
                'user_id'       => $user->id,
                'device_id'     => 'midtrans-topup',
                'jumlah'        => $topup->jumlah,
                'saldo_sebelum' => $user->saldo - $topup->jumlah,
                'saldo_sesudah' => $user->saldo,
                'status'        => 'success',
                'keterangan'    => 'Top Up via ' . $paymentType,
            ]);
        });
    }
}