<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Kantin RFID — Dashboard</title>
  <script src="https://cdn.tailwindcss.com"></script>
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=JetBrains+Mono:wght@500&display=swap" rel="stylesheet">
  <style>
    body { font-family: 'Inter', sans-serif; }
    .mono { font-family: 'JetBrains Mono', monospace; }
    @keyframes ping-once {
      0%   { transform: scale(1); opacity: 1; }
      50%  { transform: scale(1.08); opacity: 0.85; }
      100% { transform: scale(1); opacity: 1; }
    }
    .tap-flash { animation: ping-once 0.4s ease-out; }
    @keyframes slide-in {
      from { opacity: 0; transform: translateY(-8px); }
      to   { opacity: 1; transform: translateY(0); }
    }
    .slide-in { animation: slide-in 0.35s ease-out; }
  </style>
</head>
<body class="bg-gray-950 text-gray-100 min-h-screen">

  <!-- Header -->
  <header class="border-b border-gray-800 px-6 py-4 flex items-center justify-between">
    <div class="flex items-center gap-3">
      <div class="w-8 h-8 rounded-lg bg-emerald-500 flex items-center justify-center">
        <svg class="w-4 h-4 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24">
          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 3H5a2 2 0 00-2 2v4m6-6h10a2 2 0 012 2v4M9 3v18m0 0h10a2 2 0 002-2V9M9 21H5a2 2 0 01-2-2V9m0 0h18"/>
        </svg>
      </div>
      <span class="font-semibold text-lg">Kantin RFID</span>
    </div>
    <div class="flex items-center gap-2">
      <div id="status-dot" class="w-2 h-2 rounded-full bg-gray-600"></div>
      <span id="status-text" class="text-sm text-gray-400">Menghubungkan...</span>
    </div>
  </header>

  <main class="max-w-5xl mx-auto px-6 py-8 space-y-6">

    <!-- Stats Row -->
    <div class="grid grid-cols-3 gap-4">
      <div class="bg-gray-900 border border-gray-800 rounded-xl p-5">
        <p class="text-xs text-gray-500 uppercase tracking-wider mb-1">Transaksi Hari Ini</p>
        <p id="stat-count" class="text-3xl font-bold text-white mono">—</p>
      </div>
      <div class="bg-gray-900 border border-gray-800 rounded-xl p-5">
        <p class="text-xs text-gray-500 uppercase tracking-wider mb-1">Omzet Hari Ini</p>
        <p id="stat-omzet" class="text-3xl font-bold text-emerald-400 mono">—</p>
      </div>
      <div class="bg-gray-900 border border-gray-800 rounded-xl p-5">
        <p class="text-xs text-gray-500 uppercase tracking-wider mb-1">Device</p>
        <p id="stat-device" class="text-3xl font-bold text-white mono">—</p>
      </div>
    </div>

    <!-- Last Tap Panel -->
    <div id="tap-panel" class="bg-gray-900 border border-gray-800 rounded-xl p-6">
      <p class="text-xs text-gray-500 uppercase tracking-wider mb-4">Tap Terakhir</p>
      <div id="tap-idle" class="text-center py-8 text-gray-600">
        <svg class="w-12 h-12 mx-auto mb-3 opacity-30" fill="none" stroke="currentColor" viewBox="0 0 24 24">
          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M12 18h.01M8 21h8a2 2 0 002-2V5a2 2 0 00-2-2H8a2 2 0 00-2 2v14a2 2 0 002 2z"/>
        </svg>
        <p class="text-sm">Menunggu kartu ditempel...</p>
      </div>
      <div id="tap-result" class="hidden">
        <!-- Diisi oleh JS -->
      </div>
    </div>

    <!-- Transaction History -->
    <div class="bg-gray-900 border border-gray-800 rounded-xl overflow-hidden">
      <div class="px-6 py-4 border-b border-gray-800 flex items-center justify-between">
        <p class="text-sm font-medium">Riwayat Transaksi</p>
        <button onclick="loadTransactions()" class="text-xs text-emerald-400 hover:text-emerald-300">Refresh</button>
      </div>
      <div id="tx-list" class="divide-y divide-gray-800">
        <p class="text-center text-gray-600 text-sm py-8">Memuat...</p>
      </div>
    </div>

  </main>

  <script>
    // ============================================================
    // KONFIGURASI — sesuaikan dengan URL Laravel kamu
    // ============================================================
    const API_BASE = 'http://127.0.0.1:8000/api';
    const POLL_INTERVAL = 1500; // ms

    let lastTapId = null;

    // ============================================================
    // POLLING STATUS (realtime dari ESP32)
    // ============================================================
    async function pollStatus() {
      try {
        const res = await fetch(`${API_BASE}/status`);
        if (!res.ok) throw new Error('API error');
        const data = await res.json();

        setOnline(true);
        updateStats(data);

        // Tampilkan tap baru jika ada perubahan
        if (data.last_tap && data.last_tap.id !== lastTapId) {
          lastTapId = data.last_tap.id;
          showTapResult(data.last_tap, data.last_transaction);
          loadTransactions();
        }

      } catch (e) {
        setOnline(false);
      }
    }

    function setOnline(online) {
      const dot  = document.getElementById('status-dot');
      const text = document.getElementById('status-text');
      dot.className  = `w-2 h-2 rounded-full ${online ? 'bg-emerald-500' : 'bg-red-500'}`;
      text.textContent = online ? 'Terhubung' : 'Tidak terhubung';
    }

    function updateStats(data) {
      document.getElementById('stat-count').textContent  = data.total_hari_ini ?? '0';
      document.getElementById('stat-omzet').textContent  = formatRp(data.omzet_hari_ini ?? 0);
      document.getElementById('stat-device').textContent = data.last_tap?.device_id ?? '—';
    }

    // ============================================================
    // TAMPILKAN HASIL TAP
    // ============================================================
    function showTapResult(tap, tx) {
      const panel  = document.getElementById('tap-panel');
      const idle   = document.getElementById('tap-idle');
      const result = document.getElementById('tap-result');

      idle.classList.add('hidden');
      result.classList.remove('hidden');

      const isSuccess = tap.result === 'success';
      const isNotFound = tap.result === 'not_found';
      const isInsufficient = tap.result === 'insufficient';

      const colorClass = isSuccess
        ? 'border-emerald-500/30 bg-emerald-500/5'
        : 'border-red-500/30 bg-red-500/5';

      const iconColor = isSuccess ? 'text-emerald-400' : 'text-red-400';
      const badgeClass = isSuccess
        ? 'bg-emerald-500/20 text-emerald-400'
        : 'bg-red-500/20 text-red-400';

      const statusText = isSuccess
        ? 'Transaksi Berhasil'
        : isNotFound
          ? 'Kartu Tidak Terdaftar'
          : 'Saldo Tidak Cukup';

      result.innerHTML = `
        <div class="border ${colorClass} rounded-xl p-5 slide-in">
          <div class="flex items-start justify-between">
            <div class="flex items-center gap-3">
              <div class="w-10 h-10 rounded-full ${isSuccess ? 'bg-emerald-500/20' : 'bg-red-500/20'} flex items-center justify-center">
                ${isSuccess
                  ? `<svg class="w-5 h-5 ${iconColor}" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg>`
                  : `<svg class="w-5 h-5 ${iconColor}" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>`
                }
              </div>
              <div>
                <p class="font-semibold text-lg">${tx?.user?.name ?? 'Tidak dikenal'}</p>
                <p class="text-sm text-gray-500">${tx?.user?.kelas ?? tap.uid_rfid}</p>
              </div>
            </div>
            <span class="text-xs px-2 py-1 rounded-full ${badgeClass} font-medium">${statusText}</span>
          </div>
          ${isSuccess && tx ? `
            <div class="mt-4 grid grid-cols-3 gap-3">
              <div class="bg-gray-800/60 rounded-lg p-3">
                <p class="text-xs text-gray-500 mb-1">Debit</p>
                <p class="mono font-semibold text-red-400">${formatRp(tx.jumlah)}</p>
              </div>
              <div class="bg-gray-800/60 rounded-lg p-3">
                <p class="text-xs text-gray-500 mb-1">Sisa Saldo</p>
                <p class="mono font-semibold text-white">${formatRp(tx.saldo_sesudah)}</p>
              </div>
              <div class="bg-gray-800/60 rounded-lg p-3">
                <p class="text-xs text-gray-500 mb-1">Waktu</p>
                <p class="mono font-semibold text-gray-300">${formatTime(tx.created_at)}</p>
              </div>
            </div>
          ` : ''}
          <p class="text-xs text-gray-600 mt-3 mono">UID: ${tap.uid_rfid} · ${tap.device_id}</p>
        </div>
      `;

      // Flash animasi pada panel
      panel.classList.add('tap-flash');
      setTimeout(() => panel.classList.remove('tap-flash'), 400);
    }

    // ============================================================
    // LOAD RIWAYAT TRANSAKSI
    // ============================================================
    async function loadTransactions() {
      try {
        const res  = await fetch(`${API_BASE}/transactions`);
        const data = await res.json();
        renderTransactions(data.data ?? []);
      } catch (e) {
        document.getElementById('tx-list').innerHTML =
          '<p class="text-center text-gray-600 text-sm py-8">Gagal memuat data.</p>';
      }
    }

    function renderTransactions(txs) {
      const el = document.getElementById('tx-list');
      if (!txs.length) {
        el.innerHTML = '<p class="text-center text-gray-600 text-sm py-8">Belum ada transaksi hari ini.</p>';
        return;
      }
      el.innerHTML = txs.map(tx => `
        <div class="flex items-center justify-between px-6 py-3 hover:bg-gray-800/50 transition-colors">
          <div class="flex items-center gap-3">
            <div class="w-8 h-8 rounded-full bg-gray-800 flex items-center justify-center text-xs font-semibold text-gray-400">
              ${(tx.user?.name?.[0] ?? '?').toUpperCase()}
            </div>
            <div>
              <p class="text-sm font-medium">${tx.user?.name ?? 'Unknown'}</p>
              <p class="text-xs text-gray-500">${tx.keterangan ?? ''} · ${formatTime(tx.created_at)}</p>
            </div>
          </div>
          <div class="text-right">
            <p class="text-sm font-semibold mono ${tx.jumlah > 0 && tx.device_id !== 'midtrans-topup' ? 'text-red-400' : 'text-emerald-400'}">
              ${tx.device_id === 'midtrans-topup' ? '+' : '-'}${formatRp(tx.jumlah)}
            </p>
            <p class="text-xs text-gray-600 mono">Sisa: ${formatRp(tx.saldo_sesudah)}</p>
          </div>
        </div>
      `).join('');
    }

    // ============================================================
    // HELPERS
    // ============================================================
    function formatRp(val) {
      return 'Rp' + Number(val).toLocaleString('id-ID');
    }

    function formatTime(str) {
      if (!str) return '—';
      return new Date(str).toLocaleTimeString('id-ID', { hour: '2-digit', minute: '2-digit', second: '2-digit' });
    }

    // ============================================================
    // START
    // ============================================================
    pollStatus();
    loadTransactions();
    setInterval(pollStatus, POLL_INTERVAL);
  </script>
</body>
</html>