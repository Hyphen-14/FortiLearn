<?php
\App\Core\View::extend('layouts.app');

$errorCode = (int) ($code ?? 500);
$errorTitle = (string) ($title ?? "Error {$errorCode}");
$errorMessage = (string) ($message ?? 'Terjadi kesalahan saat memproses permintaan Anda.');

$accentMap = [
    401 => ['badge' => 'bg-amber-500/20 border-amber-500/40 text-amber-300', 'label' => 'OTENTIKASI DIPERLUKAN'],
    403 => ['badge' => 'bg-rose-500/20 border-rose-500/40 text-rose-300', 'label' => 'AKSES DITOLAK'],
    404 => ['badge' => 'bg-sky-500/20 border-sky-500/40 text-sky-300', 'label' => 'HALAMAN TIDAK DITEMUKAN'],
    419 => ['badge' => 'bg-amber-500/20 border-amber-500/40 text-amber-300', 'label' => 'SESI KEDALUWARSA'],
    429 => ['badge' => 'bg-amber-500/20 border-amber-500/40 text-amber-300', 'label' => 'BATAS PERMINTAAN TERCAPAI'],
];
$accent = $accentMap[$errorCode] ?? ['badge' => 'bg-rose-500/20 border-rose-500/40 text-rose-300', 'label' => 'KENDALA SISTEM'];

\App\Core\View::section('title', $errorTitle);
\App\Core\View::section('content');
?>
<div class="max-w-xl mx-auto my-8">
    <section aria-labelledby="error-page-title" class="bg-white rounded-2xl border border-slate-200/90 overflow-hidden shadow-2xs">
        <div class="p-6 sm:p-8 bg-[#090D16] text-white border-b border-slate-800">
            <div class="flex items-center justify-between gap-3 mb-3">
                <span class="px-2.5 py-1 rounded-md border text-[11px] font-mono font-bold uppercase tracking-wider <?= e($accent['badge']) ?>">
                    <?= e($accent['label']) ?>
                </span>
                <span class="text-2xl sm:text-3xl font-mono font-extrabold text-emerald-400 tabular-nums">
                    HTTP <?= e($errorCode) ?>
                </span>
            </div>
            <h1 id="error-page-title" class="text-xl sm:text-2xl font-extrabold text-white tracking-tight leading-snug">
                <?= e($errorTitle) ?>
            </h1>
        </div>

        <div class="p-6 sm:p-8 space-y-6">
            <p class="text-sm text-slate-600 leading-relaxed">
                <?= e($errorMessage) ?>
            </p>

            <div class="pt-2 border-t border-slate-100 flex flex-wrap items-center gap-3">
                <a href="<?= e(route('catalog.index')) ?>"
                   class="min-h-[44px] inline-flex items-center justify-center gap-2 px-5 py-2.5 rounded-xl bg-emerald-600 hover:bg-emerald-500 active:bg-emerald-700 text-white text-xs sm:text-sm font-bold transition shadow-xs focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-emerald-600 focus-visible:ring-offset-2">
                    <svg class="w-4 h-4 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6"/>
                    </svg>
                    <span>Kembali ke Katalog Kelas</span>
                </a>

                <?php if (! auth_check() && in_array($errorCode, [401, 403, 419], true)): ?>
                    <a href="<?= e(route('login')) ?>"
                       class="min-h-[44px] inline-flex items-center justify-center px-4 py-2.5 rounded-xl border border-slate-300 bg-white hover:bg-slate-50 text-slate-700 text-xs sm:text-sm font-bold transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-emerald-600">
                        Masuk ke Akun
                    </a>
                <?php else: ?>
                    <a href="<?= e(route('catalog.help')) ?>"
                       class="min-h-[44px] inline-flex items-center justify-center px-4 py-2.5 rounded-xl border border-slate-300 bg-white hover:bg-slate-50 text-slate-700 text-xs sm:text-sm font-bold transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-emerald-600">
                        Pusat Bantuan
                    </a>
                <?php endif; ?>
            </div>
        </div>
    </section>
</div>
<?php \App\Core\View::endSection(); ?>
