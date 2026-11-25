<?php \App\Core\View::extend('layouts.app'); ?>
<?php \App\Core\View::section('title', 'Moderasi Course'); ?>
<?php \App\Core\View::section('content'); ?>
<?php
$courseItems = $courses['items'] ?? [];
?>
<div class="max-w-6xl mx-auto space-y-6">
    <div class="border-b border-slate-200 pb-5">
        <h1 class="text-2xl font-extrabold text-slate-900 tracking-tight">Moderasi Course</h1>
        <p class="text-slate-600 text-sm mt-1">Course hanya tampil di katalog setelah Anda terbitkan. Tinjau materi sebelum memutuskan.</p>
    </div>

    <nav aria-label="Filter status course" class="flex flex-wrap gap-2">
        <?php foreach ($statuses as $value => $label): ?>
            <?php $isCurrent = ($status === $value); ?>
            <a href="<?= e(route('admin.courses.index', ['status' => $value])) ?>"
               <?= $isCurrent ? 'aria-current="page"' : '' ?>
               class="min-h-[44px] inline-flex items-center gap-2 px-4 rounded-xl border text-sm font-bold transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-emerald-600 <?= $isCurrent ? 'bg-slate-900 border-slate-900 text-white' : 'bg-white border-slate-300 text-slate-700 hover:bg-slate-50' ?>">
                <?= e($label) ?>
                <span class="font-mono text-xs tabular-nums <?= $isCurrent ? 'text-slate-300' : 'text-slate-500' ?>"><?= (int) ($counts[$value] ?? 0) ?></span>
            </a>
        <?php endforeach; ?>
    </nav>

    <div class="bg-white rounded-2xl border border-slate-200/90 shadow-2xs">
        <?php if (empty($courseItems)): ?>
            <p class="px-5 py-8 text-sm text-slate-600">
                <?php if ($status === 'pending_approval'): ?>
                    Tidak ada course yang menunggu review saat ini.
                <?php else: ?>
                    Belum ada course dengan status "<?= e($statuses[$status] ?? $status) ?>".
                <?php endif; ?>
            </p>
        <?php else: ?>
            <ul class="divide-y divide-slate-100">
                <?php foreach ($courseItems as $course): ?>
                    <?php $courseStatus = (string) ($course['status'] ?? 'draft'); ?>
                    <li class="px-5 py-4 flex flex-col md:flex-row md:items-center gap-3 md:gap-5">
                        <div class="min-w-0 flex-grow space-y-1">
                            <div class="flex flex-wrap items-center gap-2">
                                <?= \App\Core\View::partial('admin._status', ['status' => $courseStatus]) ?>
                                <span class="text-[11px] font-mono text-slate-600"><?= e($course['category'] ?? '') ?></span>
                            </div>
                            <p class="font-bold text-slate-900"><?= e($course['title'] ?? '') ?></p>
                            <p class="text-xs text-slate-600">
                                <?= e($course['instructor_name'] ?? 'Instruktur dihapus') ?> &middot; <?= (int) ($course['lessons_count'] ?? 0) ?> materi &middot;
                                Rp <?= e(number_format((float) ($course['price'] ?? 0), 0, ',', '.')) ?> &middot; diperbarui <?= e(format_date($course['updated_at'] ?? null, 'd M Y, H:i')) ?>
                            </p>
                            <?php if ($courseStatus === 'rejected' && ! empty($course['rejection_reason'])): ?>
                                <p class="text-xs text-rose-800">Alasan ditolak: <?= e($course['rejection_reason']) ?></p>
                            <?php endif; ?>
                            <?php if (! empty($course['reviewer_name'])): ?>
                                <p class="text-xs text-slate-500">Diputuskan oleh <?= e($course['reviewer_name']) ?>, <?= e(format_date($course['reviewed_at'] ?? null, 'd M Y H:i')) ?></p>
                            <?php endif; ?>
                        </div>
                        <a href="<?= e(route('admin.courses.show', $course['id'])) ?>"
                           class="shrink-0 min-h-[44px] inline-flex items-center justify-center px-4 rounded-xl <?= $courseStatus === 'pending_approval' ? 'bg-slate-900 hover:bg-slate-800 text-white' : 'border border-slate-300 text-slate-700 hover:bg-slate-50' ?> text-xs font-bold transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-emerald-600 focus-visible:ring-offset-2">
                            <?= $courseStatus === 'pending_approval' ? 'Tinjau' : 'Lihat detail' ?><span class="sr-only"> <?= e($course['title'] ?? '') ?></span>
                        </a>
                    </li>
                <?php endforeach; ?>
            </ul>
            <div class="px-5 py-3 border-t border-slate-100 empty:hidden"><?= render_pagination($courses) ?></div>
        <?php endif; ?>
    </div>
</div>
<?php \App\Core\View::endSection(); ?>
