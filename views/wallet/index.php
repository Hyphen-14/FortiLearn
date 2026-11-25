<?php
\App\Core\View::extend('layouts.app');
\App\Core\View::section('title', 'Dompet Belajar & Isi Saldo');

$walletUser = is_array($user ?? null) ? $user : (auth_user() ?? []);
$currentBalance = (float) ($walletUser['balance'] ?? 0);
$userName = (string) ($walletUser['name'] ?? 'Siswa');
$recentList = is_array($recentTransactions ?? null) ? $recentTransactions : [];
$pending = is_array($pendingTopup ?? null) ? $pendingTopup : null;
$presets = [50000, 100000, 250000, 500000, 1000000];
$initialAmount = (int) old('amount', 100000);

\App\Core\View::section('content');
?>
<div class="max-w-5xl mx-auto space-y-7">
    <!-- Section Header -->
    <div class="flex flex-col sm:flex-row sm:items-end justify-between gap-4 border-b border-slate-200 pb-5">
        <div>
            <span class="text-xs font-mono font-bold uppercase tracking-wider text-emerald-700 block mb-1">
                Dompet Digital FortiLearn
            </span>
            <h1 class="text-2xl font-extrabold text-slate-900 tracking-tight">Kelola Saldo &amp; Isi Ulang (Top-Up)</h1>
            <p class="text-slate-600 text-sm mt-1">
                Tambahkan saldo belajar dengan mudah untuk membeli berbagai kursus pilihan secara instan.
            </p>
        </div>
        <a href="<?= e(route('transactions.index')) ?>"
           class="min-h-[44px] inline-flex items-center px-4 py-2 rounded-xl bg-white border border-slate-200/90 hover:bg-slate-50 text-xs font-bold text-slate-700 transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-emerald-600">
            Lihat Riwayat Pembelian
        </a>
    </div>

    <?php if ($pending !== null): ?>
        <section aria-label="Permintaan Top-Up Menunggu Pembayaran" class="p-5 rounded-2xl bg-amber-50 border border-amber-200 text-amber-950 flex flex-col sm:flex-row sm:items-center justify-between gap-4 shadow-2xs">
            <div class="space-y-1">
                <div class="flex items-center gap-2">
                    <span class="px-2.5 py-0.5 rounded-full bg-amber-200/80 text-amber-900 text-[11px] font-mono font-bold uppercase">
                        Menunggu Pembayaran
                    </span>
                    <span class="text-xs font-mono font-bold text-amber-800 tabular-nums">
                        <?= e($pending['reference_number'] ?? '') ?>
                    </span>
                </div>
                <div class="text-sm font-bold text-slate-900">
                    Permintaan isi ulang sebesar <span class="font-mono tabular-nums">Rp <?= e(number_format((float) ($pending['amount'] ?? 0), 0, ',', '.')) ?></span> sedang menunggu penyelesaian.
                </div>
                <p class="text-xs text-amber-800">
                    Diajukan pada <?= e(format_date($pending['created_at'] ?? null, 'd M Y, H:i')) ?>. Saldo akan bertambah setelah transaksi terverifikasi.
                </p>
            </div>
            <?php if (! empty($pending['id'])): ?>
                <a href="<?= e(route('transactions.show', $pending['id'])) ?>"
                   class="min-h-[40px] inline-flex items-center justify-center px-4 py-2 rounded-xl bg-white border border-amber-300 hover:bg-amber-100/60 text-xs font-bold text-amber-950 shrink-0 transition">
                    Lihat Detail Tagihan
                </a>
            <?php endif; ?>
        </section>
    <?php endif; ?>

    <!-- Balance Card & Interactive Top-Up Calculator Grid -->
    <div class="grid grid-cols-1 lg:grid-cols-12 gap-6 items-stretch">
        <!-- Left: Deep Obsidian Wallet Card (5 Cols) -->
        <section aria-label="Status Saldo dan Proyeksi"
                 id="wallet-ledger-card"
                 data-current-balance="<?= e((string) $currentBalance) ?>"
                 class="lg:col-span-5 bg-[#090D16] text-white rounded-2xl border border-slate-800 p-6 flex flex-col justify-between shadow-sm">
            <div class="space-y-6">
                <div class="flex items-center justify-between border-b border-slate-800 pb-4">
                    <div>
                        <span class="text-xs text-slate-400 block">Pemilik Akun</span>
                        <span class="text-sm font-bold text-white"><?= e($userName) ?></span>
                    </div>
                    <span class="px-2.5 py-1 rounded-full bg-emerald-500/15 border border-emerald-500/30 text-emerald-400 text-xs font-bold">
                        Aktif
                    </span>
                </div>

                <div>
                    <span class="text-xs text-slate-400 block mb-1">Saldo Tersedia Saat Ini</span>
                    <div class="text-3xl font-mono font-extrabold text-white tabular-nums tracking-tight">
                        Rp <?= e(number_format($currentBalance, 0, ',', '.')) ?>
                    </div>
                </div>

                <!-- Live Balance Calculator Readout -->
                <div class="p-4 rounded-xl bg-slate-900/90 border border-slate-800 space-y-2.5">
                    <div class="flex items-center justify-between text-xs">
                        <span class="text-slate-400 font-medium">Nominal Isi Ulang:</span>
                        <span id="delta-amount" class="font-mono font-bold text-emerald-400 tabular-nums">
                            + Rp <?= e(number_format($initialAmount, 0, ',', '.')) ?>
                        </span>
                    </div>
                    <div class="pt-2.5 border-t border-slate-800 flex items-baseline justify-between">
                        <span class="text-xs font-semibold text-slate-300">Estimasi Saldo Akhir:</span>
                        <span id="projected-balance" class="text-lg font-mono font-extrabold text-emerald-400 tabular-nums">
                            Rp <?= e(number_format($currentBalance + $initialAmount, 0, ',', '.')) ?>
                        </span>
                    </div>
                </div>
            </div>

            <div class="pt-6 mt-6 border-t border-slate-800 text-xs text-slate-400 space-y-1">
                <div class="flex items-center gap-2 text-slate-200 font-semibold">
                    <span class="w-2 h-2 rounded-full bg-emerald-400"></span>
                    <span>Transaksi Terlindungi Tanpa Biaya Admin</span>
                </div>
                <p class="text-[11px] text-slate-400 leading-relaxed">
                    Saldo dompet belajar dapat digunakan kapan saja untuk membuka seluruh kelas di katalog FortiLearn.
                </p>
            </div>
        </section>

        <!-- Right: Interactive Top-Up Form (7 Cols) -->
        <section aria-labelledby="topup-form-heading" class="lg:col-span-7 bg-white rounded-2xl border border-slate-200/90 p-6 md:p-8 flex flex-col justify-between shadow-2xs">
            <div>
                <h2 id="topup-form-heading" class="text-lg font-extrabold text-slate-900 mb-1">Isi Ulang Saldo Belajar</h2>
                <p class="text-xs text-slate-500 mb-6">
                    Pilih nominal cepat di bawah ini, geser pengatur jumlah, atau ketik nominal yang Anda inginkan.
                </p>

                <form id="topup-form" action="<?= e(route('wallet.topup')) ?>" method="POST" class="space-y-6">
                    <?= csrf_field() ?>

                    <!-- Preset Nominal Buttons -->
                    <div>
                        <span class="block text-xs font-bold text-slate-700 mb-2.5">
                            Pilih Nominal Instan
                        </span>
                        <div class="grid grid-cols-2 sm:grid-cols-5 gap-2">
                            <?php foreach ($presets as $preset): ?>
                                <button type="button"
                                        data-preset-amount="<?= e($preset) ?>"
                                        class="min-h-[44px] py-2 px-2.5 text-xs font-mono font-bold rounded-xl border border-slate-200 bg-white hover:border-emerald-600 hover:bg-emerald-50/50 text-slate-800 transition tabular-nums focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-emerald-600">
                                    +<?= e(number_format($preset / 1000, 0, ',', '.')) ?>rb
                                </button>
                            <?php endforeach; ?>
                        </div>
                    </div>

                    <!-- Interactive Range Slider -->
                    <div>
                        <div class="flex justify-between items-center text-xs mb-2">
                            <label for="amount-slider" class="font-bold text-slate-700">
                                Atur Jumlah dengan Penggeser
                            </label>
                            <span class="font-mono text-slate-500 tabular-nums">Kelipatan Rp 10.000</span>
                        </div>
                        <input type="range"
                               id="amount-slider"
                               min="10000"
                               max="2000000"
                               step="10000"
                               value="<?= e(min(2000000, max(10000, $initialAmount))) ?>"
                               class="w-full h-2 bg-slate-200 rounded-lg accent-emerald-600 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-emerald-600">
                        <div class="flex justify-between text-[11px] font-mono text-slate-400 mt-1 tabular-nums">
                            <span>Rp 10.000</span>
                            <span>Rp 1.000.000</span>
                            <span>Rp 2.000.000+</span>
                        </div>
                    </div>

                    <!-- Exact Numeric Input -->
                    <div>
                        <label for="amount" class="block text-xs font-bold text-slate-700 mb-1.5">
                            Nominal Top-Up (Rupiah)
                        </label>
                        <div class="relative">
                            <div class="absolute inset-y-0 left-0 pl-3.5 flex items-center pointer-events-none text-slate-500 font-mono font-bold text-sm">
                                Rp
                            </div>
                            <input type="number"
                                   name="amount"
                                   id="amount"
                                   inputmode="numeric"
                                   required
                                   min="10000"
                                   max="10000000"
                                   step="1000"
                                   value="<?= e($initialAmount) ?>"
                                   placeholder="100000"
                                   class="w-full min-h-[44px] pl-11 pr-4 py-2.5 rounded-xl border border-slate-300 bg-white font-mono text-slate-900 tabular-nums focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-emerald-600 focus-visible:border-emerald-600 transition text-sm font-bold">
                        </div>
                        <span class="text-xs text-slate-500 mt-1.5 block tabular-nums">
                            Minimal pengisian Rp 10.000 hingga maksimal Rp 10.000.000 per transaksi.
                        </span>
                    </div>

                    <button type="submit"
                            class="w-full min-h-[44px] py-3 px-5 bg-emerald-600 hover:bg-emerald-500 active:bg-emerald-700 text-white font-bold rounded-xl transition text-sm shadow-xs focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-emerald-600 focus-visible:ring-offset-2">
                        Lanjutkan ke Menu Pembayaran
                    </button>
                </form>
            </div>
        </section>
    </div>

    <?php if (! empty($pendingTopup)): ?>
    <section aria-labelledby="payment-menu-heading" class="bg-white rounded-2xl border-2 border-amber-300 overflow-hidden shadow-sm">
        <div class="p-5 sm:px-6 bg-amber-50 border-b border-amber-200 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
            <div>
                <span class="text-[11px] font-mono font-bold uppercase tracking-wider text-amber-800 block">
                    Menu Pembayaran (Simulasi Top-Up)
                </span>
                <h2 id="payment-menu-heading" class="text-base font-extrabold text-slate-900">
                    Menunggu Pembayaran Sebesar Rp <?= e(number_format((float) ($pendingTopup['amount'] ?? 0), 0, ',', '.')) ?>
                </h2>
            </div>
            <span class="px-3 py-1 rounded-full bg-amber-200/80 text-amber-900 text-xs font-bold shrink-0">
                Status: Menunggu Pembayaran
            </span>
        </div>

        <div class="p-6 grid grid-cols-1 md:grid-cols-2 gap-6 items-center">
            <div class="space-y-3 text-xs text-slate-600">
                <div class="p-3.5 rounded-xl bg-slate-50 border border-slate-200 space-y-1.5 font-mono tabular-nums">
                    <div class="flex justify-between">
                        <span class="text-slate-500">No. Referensi:</span>
                        <span class="font-bold text-slate-900"><?= e($pendingTopup['reference_number'] ?? '') ?></span>
                    </div>
                    <div class="flex justify-between">
                        <span class="text-slate-500">Virtual Account:</span>
                        <span class="font-bold text-slate-900">88019-<?= e(str_pad((string) ($user['id'] ?? 1), 4, '0', STR_PAD_LEFT)) ?>-<?= e(substr(preg_replace('/[^0-9]/', '', (string) ($pendingTopup['reference_number'] ?? '') . '4821') ?? '4821', 0, 4)) ?></span>
                    </div>
                    <div class="flex justify-between">
                        <span class="text-slate-500">Total Tagihan:</span>
                        <span class="font-bold text-emerald-700">Rp <?= e(number_format((float) ($pendingTopup['amount'] ?? 0), 0, ',', '.')) ?></span>
                    </div>
                </div>
                <p class="leading-relaxed text-slate-600">
                    Transfer sesuai nominal di atas melalui Virtual Account atau QRIS. Karena fitur ini berjalan dalam mode <strong>simulasi pembayaran</strong>, proses berhenti pada tahap tagihan ini dan saldo akun Anda tidak bertambah secara otomatis.
                </p>
            </div>

            <div class="p-4 rounded-xl bg-slate-50 border border-slate-200 flex flex-col items-center justify-center text-center space-y-2">
                <div class="w-24 h-24 rounded-xl bg-white border border-slate-200 flex items-center justify-center text-slate-400">
                    <svg class="w-12 h-12" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M12 4v1m6 11h2m-6 0h-2v4m0-11v3m0 0h.01M12 12h4.01M16 20h4M4 12h4m12 0h.01M5 8h2a1 1 0 001-1V5a1 1 0 00-1-1H5a1 1 0 00-1 1v2a1 1 0 001 1zm12 0h2a1 1 0 001-1V5a1 1 0 00-1-1h-2a1 1 0 00-1 1v2a1 1 0 001 1zM5 20h2a1 1 0 001-1v-2a1 1 0 00-1-1H5a1 1 0 00-1 1v2a1 1 0 001 1z"/>
                    </svg>
                </div>
                <span class="text-[11px] font-mono font-bold text-slate-700">QRIS Simulasi Pembayaran</span>
            </div>
        </div>
    </section>
    <?php endif; ?>

    <!-- Recent Wallet Activity -->
    <section aria-labelledby="recent-activity-heading" class="bg-white rounded-2xl border border-slate-200/90 overflow-hidden shadow-2xs">
        <div class="p-6 border-b border-slate-100 flex flex-col sm:flex-row sm:items-center justify-between gap-2">
            <div>
                <h2 id="recent-activity-heading" class="text-base font-extrabold text-slate-900">Aktivitas Dompet Terakhir</h2>
                <p class="text-xs text-slate-500">Menampilkan 5 transaksi terbaru pada akun Anda.</p>
            </div>
            <a href="<?= e(route('transactions.index')) ?>"
               class="min-h-[38px] inline-flex items-center px-3.5 py-1.5 rounded-xl bg-slate-100 hover:bg-slate-200 text-xs font-bold text-slate-800 transition">
                Lihat Semua Riwayat
            </a>
        </div>

        <div class="divide-y divide-slate-100">
            <?php if (! empty($recentList)): ?>
                <?php foreach ($recentList as $trx): ?>
                    <?php
                    $isTopup = ($trx['type'] ?? '') === 'topup';
                    $trxStatus = (string) ($trx['status'] ?? 'completed');
                    ?>
                    <div class="p-4 sm:px-6 flex flex-col sm:flex-row sm:items-center justify-between gap-3 hover:bg-slate-50/80 transition">
                        <div class="flex items-start sm:items-center gap-3.5">
                            <div class="w-10 h-10 rounded-xl flex items-center justify-center shrink-0 font-bold text-xs <?= $isTopup ? 'bg-emerald-100 text-emerald-700' : 'bg-slate-100 text-slate-700' ?>">
                                <?= e($isTopup ? '+' : '-') ?>
                            </div>
                            <div>
                                <div class="flex flex-wrap items-center gap-2">
                                    <span class="text-sm font-bold text-slate-900"><?= e($trx['description'] ?? '') ?></span>
                                    <?php if ($trxStatus === 'pending'): ?>
                                        <span class="px-2 py-0.5 rounded-full bg-amber-100 text-amber-800 text-[10px] font-bold">Menunggu</span>
                                    <?php elseif ($trxStatus === 'failed'): ?>
                                        <span class="px-2 py-0.5 rounded-full bg-rose-100 text-rose-800 text-[10px] font-bold">Gagal</span>
                                    <?php endif; ?>
                                </div>
                                <div class="text-xs text-slate-500 font-mono tabular-nums mt-0.5">
                                    <?= e(format_date($trx['created_at'] ?? null, 'd M Y, H:i')) ?> &bull; No. Ref: <span class="text-slate-700 font-semibold"><?= e($trx['reference_number'] ?? '') ?></span>
                                </div>
                            </div>
                        </div>

                        <div class="flex sm:flex-col items-center sm:items-end justify-between gap-1.5">
                            <div class="text-sm font-mono font-extrabold tabular-nums <?= $isTopup ? 'text-emerald-700' : 'text-slate-900' ?>">
                                <?= e($isTopup ? '+' : '-') ?> Rp <?= e(number_format((float) ($trx['amount'] ?? 0), 0, ',', '.')) ?>
                            </div>
                            <a href="<?= e(route('transactions.show', $trx['id'])) ?>"
                               class="text-xs font-bold text-emerald-700 hover:underline">
                                Lihat Kwitansi
                            </a>
                        </div>
                    </div>
                <?php endforeach; ?>
            <?php else: ?>
                <div class="p-10 text-center text-sm text-slate-500">
                    Belum ada riwayat transaksi pada dompet Anda.
                </div>
            <?php endif; ?>
        </div>
    </section>
</div>

<script>
    (function () {
        'use strict';

        const ledgerCard = document.getElementById('wallet-ledger-card');
        const amountInput = document.getElementById('amount');
        const amountSlider = document.getElementById('amount-slider');
        const deltaEl = document.getElementById('delta-amount');
        const projectedEl = document.getElementById('projected-balance');
        const presetButtons = document.querySelectorAll('[data-preset-amount]');

        if (!ledgerCard || !amountInput || !deltaEl || !projectedEl) return;

        const baseBalance = parseFloat(ledgerCard.getAttribute('data-current-balance') || '0') || 0;
        const idrFormatter = new Intl.NumberFormat('id-ID');

        function updateProjection(rawVal) {
            const parsed = Math.max(0, Math.min(10000000, parseInt(rawVal, 10) || 0));
            const projected = baseBalance + parsed;

            deltaEl.textContent = '+ Rp ' + idrFormatter.format(parsed);
            projectedEl.textContent = 'Rp ' + idrFormatter.format(projected);

            presetButtons.forEach((btn) => {
                const btnVal = parseInt(btn.getAttribute('data-preset-amount'), 10);
                if (btnVal === parsed) {
                    btn.classList.add('border-emerald-600', 'bg-emerald-50', 'text-emerald-800');
                } else {
                    btn.classList.remove('border-emerald-600', 'bg-emerald-50', 'text-emerald-800');
                }
            });
        }

        presetButtons.forEach((btn) => {
            btn.addEventListener('click', () => {
                const value = btn.getAttribute('data-preset-amount') || '100000';
                amountInput.value = value;
                if (amountSlider) {
                    amountSlider.value = Math.min(2000000, parseInt(value, 10));
                }
                updateProjection(value);
            });
        });

        if (amountSlider) {
            amountSlider.addEventListener('input', () => {
                amountInput.value = amountSlider.value;
                updateProjection(amountSlider.value);
            });
        }

        amountInput.addEventListener('input', () => {
            if (amountSlider) {
                const clamped = Math.max(10000, Math.min(2000000, parseInt(amountInput.value, 10) || 10000));
                amountSlider.value = String(clamped);
            }
            updateProjection(amountInput.value);
        });

        updateProjection(amountInput.value);
    })();
</script>
<?php \App\Core\View::endSection(); ?>
