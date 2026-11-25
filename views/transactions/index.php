<?php
\App\Core\View::extend('layouts.app');
\App\Core\View::section('title', 'Riwayat Transaksi & Pembelian');

$trxItems = is_array($transactions['items'] ?? null) ? $transactions['items'] : [];
$paginationHtml = is_array($transactions ?? null) ? render_pagination($transactions) : '';

\App\Core\View::section('content');
?>
<div class="max-w-6xl mx-auto space-y-6">
    <div class="flex flex-col sm:flex-row justify-between items-start sm:items-end gap-4 border-b border-slate-200 pb-5">
        <div>
            <span class="text-xs font-mono font-bold uppercase tracking-wider text-emerald-700 block mb-1">
                Catatan Transaksi Akun
            </span>
            <h1 class="text-2xl font-extrabold text-slate-900 tracking-tight">Riwayat Pembelian &amp; Isi Saldo</h1>
            <p class="text-slate-600 text-sm mt-1">
                Daftar lengkap aktivitas pengisian saldo dompet dan pembelian kelas online Anda.
            </p>
        </div>

        <a href="<?= e(route('wallet.index')) ?>"
           class="min-h-[44px] inline-flex items-center px-4 py-2 bg-white hover:bg-slate-50 text-slate-700 font-bold text-xs rounded-xl transition border border-slate-200/90 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-emerald-600">
            Buka Dompet Belajar
        </a>
    </div>

    <div class="bg-white rounded-2xl border border-slate-200/90 overflow-hidden shadow-2xs">
        <div class="overflow-x-auto">
            <table class="w-full text-left text-sm">
                <thead class="bg-[#090D16] text-slate-300 text-xs uppercase tracking-wider border-b border-slate-800">
                    <tr>
                        <th scope="col" class="px-6 py-4 font-bold">No. Referensi &amp; Waktu</th>
                        <th scope="col" class="px-6 py-4 font-bold">Jenis Transaksi</th>
                        <th scope="col" class="px-6 py-4 font-bold">Keterangan / Kelas</th>
                        <th scope="col" class="px-6 py-4 font-bold text-right">Nominal</th>
                        <th scope="col" class="px-6 py-4 font-bold text-right">Sisa Saldo</th>
                        <th scope="col" class="px-6 py-4 font-bold text-center">Bukti</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 text-slate-700">
                    <?php if (! empty($trxItems)): ?>
                        <?php foreach ($trxItems as $trx): ?>
                            <?php
                            $isTopup = ($trx['type'] ?? '') === 'topup';
                            $trxStatus = (string) ($trx['status'] ?? 'completed');
                            ?>
                            <tr class="hover:bg-slate-50/80 transition">
                                <td class="px-6 py-4 whitespace-nowrap">
                                    <div class="font-mono font-bold text-slate-900 text-xs tabular-nums"><?= e($trx['reference_number'] ?? '') ?></div>
                                    <div class="text-[11px] font-mono text-slate-500 mt-0.5 tabular-nums"><?= e(format_date($trx['created_at'] ?? null, 'd M Y, H:i')) ?></div>
                                </td>
                                <td class="px-6 py-4 whitespace-nowrap">
                                    <div class="flex items-center gap-1.5">
                                        <?php if ($isTopup): ?>
                                            <span class="px-2.5 py-1 rounded-full bg-emerald-100 text-emerald-800 text-xs font-bold">
                                                Isi Saldo
                                            </span>
                                        <?php else: ?>
                                            <span class="px-2.5 py-1 rounded-full bg-slate-100 text-slate-800 text-xs font-bold">
                                                Pembelian Kelas
                                            </span>
                                        <?php endif; ?>

                                        <?php if ($trxStatus === 'pending'): ?>
                                            <span class="px-2 py-0.5 rounded-full bg-amber-100 text-amber-800 text-[10px] font-bold">
                                                Pending
                                            </span>
                                        <?php elseif ($trxStatus === 'failed'): ?>
                                            <span class="px-2 py-0.5 rounded-full bg-rose-100 text-rose-800 text-[10px] font-bold">
                                                Gagal
                                            </span>
                                        <?php endif; ?>
                                    </div>
                                </td>
                                <td class="px-6 py-4">
                                    <div class="font-bold text-slate-900"><?= e($trx['description'] ?? '') ?></div>
                                    <?php if (! empty($trx['course_title'])): ?>
                                        <div class="text-xs text-slate-500 mt-0.5">
                                            <?php if (! empty($trx['course_slug'])): ?>
                                                Kelas: <a href="<?= e(route('catalog.show', $trx['course_slug'])) ?>" class="font-semibold text-emerald-700 hover:underline"><?= e($trx['course_title']) ?></a>
                                            <?php else: ?>
                                                Kelas: <?= e($trx['course_title']) ?>
                                            <?php endif; ?>
                                        </div>
                                    <?php endif; ?>
                                </td>
                                <td class="px-6 py-4 whitespace-nowrap text-right font-mono font-extrabold tabular-nums <?= $isTopup ? 'text-emerald-700' : 'text-slate-900' ?>">
                                    <?= e($isTopup ? '+' : '-') ?> Rp <?= e(number_format((float) ($trx['amount'] ?? 0), 0, ',', '.')) ?>
                                </td>
                                <td class="px-6 py-4 whitespace-nowrap text-right text-xs font-mono font-semibold text-slate-600 tabular-nums">
                                    Rp <?= e(number_format((float) ($trx['balance_after'] ?? 0), 0, ',', '.')) ?>
                                </td>
                                <td class="px-6 py-4 whitespace-nowrap text-center">
                                    <a href="<?= e(route('transactions.show', $trx['id'])) ?>"
                                       class="min-h-[38px] inline-flex items-center justify-center gap-1.5 px-3.5 py-1.5 rounded-xl border border-slate-200 bg-white hover:bg-[#090D16] hover:text-white hover:border-[#090D16] text-xs font-bold text-slate-700 transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-emerald-600">
                                        <span>Kwitansi</span>
                                    </a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr>
                            <td colspan="6" class="px-6 py-12 text-center text-slate-500 text-sm">
                                Belum ada catatan transaksi pada akun Anda.
                            </td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>

        <?php if ($paginationHtml !== ''): ?>
            <div class="p-4 border-t border-slate-100 bg-slate-50">
                <?= $paginationHtml ?>
            </div>
        <?php endif; ?>
    </div>
</div>
<?php \App\Core\View::endSection(); ?>
