<?php \App\Core\View::extend('layouts.instructor'); ?>
<?php \App\Core\View::section('title', 'Kursus Saya'); ?>
<?php \App\Core\View::section('content'); ?>
<?php
$statusMap = [
    'draft' => ['Draft', 'bg-slate-100 text-slate-700 border-slate-200'],
    'pending_approval' => ['Menunggu Persetujuan', 'bg-amber-50 text-amber-800 border-amber-200'],
    'published' => ['Terbit', 'bg-emerald-50 text-emerald-800 border-emerald-200'],
    'rejected' => ['Ditolak', 'bg-rose-50 text-rose-700 border-rose-200'],
];
$statCards = [
    ['Total Course', (int) ($stats['total'] ?? 0)],
    ['Terbit', (int) ($stats['published'] ?? 0)],
    ['Menunggu Review', (int) ($stats['pending'] ?? 0)],
    ['Total Siswa', (int) ($stats['students'] ?? 0)],
];
?>
<div class="max-w-6xl mx-auto space-y-7">
    <div class="flex flex-col sm:flex-row sm:items-end justify-between gap-4 border-b border-slate-200 pb-5">
        <div>
            <span class="text-xs font-mono font-bold uppercase tracking-wider text-emerald-700 block mb-1">Kursus Saya</span>
            <h1 class="text-2xl font-extrabold text-slate-900 tracking-tight">Kelola Course Anda</h1>
            <p class="text-slate-600 text-sm mt-1">Buat course, susun kurikulum, dan unggah materi video/PDF dengan pemeriksaan keamanan otomatis.</p>
        </div>
        <a href="<?= e(route('instructor.courses.create')) ?>"
           class="min-h-[44px] inline-flex items-center justify-center px-5 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-sm font-bold transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-emerald-600 focus-visible:ring-offset-2">
            + Buat Course Baru
        </a>
    </div>

    <div class="grid grid-cols-2 lg:grid-cols-4 gap-4">
        <?php foreach ($statCards as [$label, $value]): ?>
            <div class="bg-white rounded-2xl border border-slate-200/90 p-4 shadow-2xs">
                <span class="text-xs text-slate-500 block"><?= e($label) ?></span>
                <span class="text-2xl font-mono font-extrabold text-slate-900 tabular-nums"><?= $value ?></span>
            </div>
        <?php endforeach; ?>
    </div>

    <?php if (empty($courses)): ?>
        <div class="bg-white rounded-2xl border border-dashed border-slate-300 p-10 text-center">
            <p class="text-slate-700 font-bold">Belum ada course.</p>
            <p class="text-slate-500 text-sm mt-1">Mulai dengan membuat course pertama Anda.</p>
        </div>
    <?php else: ?>
        <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-5">
            <?php foreach ($courses as $course): ?>
                <?php
                $courseStatus = (string) ($course['status'] ?? 'draft');
                [$label, $badge] = $statusMap[$courseStatus] ?? [$courseStatus, 'bg-slate-100 text-slate-700 border-slate-200'];
                ?>
                <article class="bg-white rounded-2xl border border-slate-200/90 overflow-hidden flex flex-col shadow-2xs">
                    <div class="h-36 bg-[#090D16] flex items-center justify-center overflow-hidden">
                        <?php if (! empty($course['thumbnail'])): ?>
                            <img src="<?= e(route('course.thumbnail', $course['id'])) ?>" alt="Thumbnail <?= e($course['title'] ?? '') ?>" class="w-full h-full object-cover" loading="lazy">
                        <?php else: ?>
                            <span class="text-emerald-400 font-mono text-xs">Tanpa thumbnail</span>
                        <?php endif; ?>
                    </div>
                    <div class="p-4 flex-grow flex flex-col gap-3">
                        <div class="flex items-center justify-between gap-2">
                            <span class="px-2.5 py-0.5 rounded-full border text-[11px] font-bold <?= e($badge) ?>"><?= e($label) ?></span>
                            <span class="text-[11px] font-mono text-slate-500"><?= e($course['category'] ?? '') ?></span>
                        </div>
                        <h2 class="font-extrabold text-slate-900 leading-snug"><?= e($course['title'] ?? '') ?></h2>
                        <?php if ($courseStatus === 'rejected' && ! empty($course['rejection_reason'])): ?>
                            <p class="text-xs text-rose-800 bg-rose-50 border border-rose-200 rounded-xl px-3 py-2">
                                Alasan ditolak admin: <?= e($course['rejection_reason']) ?>
                            </p>
                        <?php endif; ?>
                        <div class="text-xs text-slate-500 flex items-center gap-3 mt-auto">
                            <span><?= (int) ($course['lessons_count'] ?? 0) ?> materi</span>
                            <span><?= (int) ($course['enrollments_count'] ?? 0) ?> siswa</span>
                            <span class="ml-auto font-mono font-bold text-slate-800">Rp <?= e(number_format((float) ($course['price'] ?? 0), 0, ',', '.')) ?></span>
                        </div>
                        <a href="<?= e(route('instructor.courses.edit', $course['id'])) ?>"
                           class="min-h-[44px] inline-flex items-center justify-center rounded-xl bg-slate-900 hover:bg-slate-800 text-white text-xs font-bold transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-emerald-600 focus-visible:ring-offset-2">
                            Kelola Kurikulum &amp; Materi
                        </a>
                    </div>
                </article>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</div>
<?php \App\Core\View::endSection(); ?>
