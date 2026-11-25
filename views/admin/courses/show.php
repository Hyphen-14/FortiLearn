<?php \App\Core\View::extend('layouts.app'); ?>
<?php \App\Core\View::section('title', 'Tinjau Course'); ?>
<?php \App\Core\View::section('content'); ?>
<?php
$courseStatus = (string) ($course['status'] ?? 'draft');
$lessons = $course['lessons'] ?? [];
$approvedTs = ! empty($course['approved_at']) ? strtotime((string) $course['approved_at']) : false;
?>
<div class="max-w-4xl mx-auto space-y-6">
    <a href="<?= e(route('admin.courses.index', ['status' => $courseStatus])) ?>" class="inline-flex items-center min-h-[44px] text-xs font-bold text-emerald-700 hover:underline focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-emerald-600 rounded">
        Kembali ke daftar <?= e($statuses[$courseStatus] ?? '') ?>
    </a>

    <div class="bg-white rounded-2xl border border-slate-200/90 shadow-2xs p-5 md:p-6 space-y-3">
        <div class="flex flex-wrap items-center gap-2">
            <?= \App\Core\View::partial('admin._status', ['status' => $courseStatus]) ?>
            <span class="text-[11px] font-mono text-slate-600"><?= e($course['category'] ?? '') ?></span>
        </div>
        <h1 class="text-2xl font-extrabold text-slate-900 tracking-tight"><?= e($course['title'] ?? '') ?></h1>
        <p class="text-sm text-slate-600">
            <?= e($course['instructor_name'] ?? 'Instruktur dihapus') ?>
            <?php if (! empty($course['instructor_email'])): ?>
                (<?= e($course['instructor_email']) ?>)
            <?php endif; ?>
            &middot; Rp <?= e(number_format((float) ($course['price'] ?? 0), 0, ',', '.')) ?>
        </p>
        <p class="text-sm text-slate-800 whitespace-pre-line"><?= e($course['description'] ?? '') ?></p>
    </div>

    <section aria-labelledby="lessons-heading" class="bg-white rounded-2xl border border-slate-200/90 shadow-2xs">
        <div class="px-5 py-4 border-b border-slate-100">
            <h2 id="lessons-heading" class="font-extrabold text-slate-900">Materi (<?= count($lessons) ?>)</h2>
            <p class="text-xs text-slate-600 mt-0.5">Buka setiap materi untuk memastikan isinya sesuai deskripsi course.</p>
        </div>
        <?php if (empty($lessons)): ?>
            <p class="px-5 py-8 text-sm text-slate-600">Course ini belum punya materi. Tolak dengan alasan agar instruktur melengkapinya.</p>
        <?php else: ?>
            <ol class="divide-y divide-slate-100">
                <?php foreach ($lessons as $lesson): ?>
                    <?php
                    $lessonCreatedTs = ! empty($lesson['created_at']) ? strtotime((string) $lesson['created_at']) : false;
                    $isNewSinceApproved = $approvedTs !== false && $lessonCreatedTs !== false && $lessonCreatedTs > $approvedTs;
                    ?>
                    <li class="px-5 py-3 flex flex-col sm:flex-row sm:items-center gap-2 sm:gap-4">
                        <div class="min-w-0 flex-grow">
                            <p class="font-bold text-slate-900">
                                <?= (int) ($lesson['lesson_order'] ?? 1) ?>. <?= e($lesson['title'] ?? '') ?>
                                <?php if ($isNewSinceApproved): ?>
                                    <span class="ml-1 px-2 py-0.5 rounded-full border border-amber-200 bg-amber-50 text-amber-800 text-[11px] font-bold">Baru sejak terakhir disetujui</span>
                                <?php endif; ?>
                            </p>
                            <p class="text-xs text-slate-600"><?= e(strtoupper((string) ($lesson['content_type'] ?? ''))) ?> &middot; <?= e($lesson['original_filename'] ?? '') ?></p>
                        </div>
                        <a href="<?= e(route('lesson.stream', ['course' => $course['id'], 'lesson' => $lesson['id']])) ?>" target="_blank" rel="noopener"
                           class="shrink-0 min-h-[44px] inline-flex items-center justify-center px-4 rounded-xl border border-slate-300 text-slate-700 hover:bg-slate-50 text-xs font-bold focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-emerald-600">
                            Buka materi<span class="sr-only"> <?= e($lesson['title'] ?? '') ?> (tab baru)</span>
                        </a>
                    </li>
                <?php endforeach; ?>
            </ol>
        <?php endif; ?>
    </section>

    <?php if ($courseStatus === 'pending_approval'): ?>
        <section aria-labelledby="decision-heading" class="bg-white rounded-2xl border border-slate-200/90 shadow-2xs p-5 md:p-6 space-y-5">
            <h2 id="decision-heading" class="font-extrabold text-slate-900">Keputusan</h2>

            <form method="POST" action="<?= e(route('admin.courses.approve', $course['id'])) ?>">
                <?= csrf_field() ?>
                <?= method_field('PATCH') ?>
                <button type="submit" class="w-full sm:w-auto min-h-[44px] px-5 rounded-xl bg-emerald-700 hover:bg-emerald-800 text-white text-sm font-bold focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-emerald-600 focus-visible:ring-offset-2">
                    Terbitkan ke katalog
                </button>
            </form>

            <form method="POST" action="<?= e(route('admin.courses.reject', $course['id'])) ?>" class="pt-5 border-t border-slate-100 space-y-2">
                <?= csrf_field() ?>
                <?= method_field('PATCH') ?>
                <label for="reason" class="block text-xs font-bold text-slate-700">Alasan penolakan (dikirim ke instruktur)</label>
                <textarea id="reason" name="reason" rows="3" required minlength="5" maxlength="500"
                          aria-describedby="reason-hint"
                          class="w-full px-3.5 py-2.5 rounded-xl border border-slate-300 bg-white text-slate-900 text-sm focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-emerald-600 focus-visible:border-emerald-600"><?= e(old('reason', '')) ?></textarea>
                <p id="reason-hint" class="text-xs text-slate-600">5 sampai 500 karakter. Sebutkan materi atau bagian yang perlu diperbaiki.</p>
                <button type="submit" class="w-full sm:w-auto min-h-[44px] px-5 rounded-xl border border-rose-300 text-rose-700 hover:bg-rose-50 text-sm font-bold focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-rose-600">
                    Tolak course
                </button>
            </form>
        </section>
    <?php else: ?>
        <section class="bg-slate-50 rounded-2xl border border-slate-200 p-5 text-sm text-slate-700 space-y-1">
            <?php if (! empty($course['reviewer_name'])): ?>
                <p>Diputuskan oleh <strong><?= e($course['reviewer_name']) ?></strong> pada <?= e(format_date($course['reviewed_at'] ?? null, 'd M Y H:i')) ?>.</p>
            <?php endif; ?>
            <?php if ($courseStatus === 'rejected' && ! empty($course['rejection_reason'])): ?>
                <p>Alasan: <?= e($course['rejection_reason']) ?></p>
            <?php endif; ?>
            <?php if ($courseStatus === 'draft'): ?>
                <p>Course masih draft. Keputusan bisa diambil setelah instruktur mengajukannya.</p>
            <?php endif; ?>
        </section>
    <?php endif; ?>
</div>
<?php \App\Core\View::endSection(); ?>
