<?php
$btnDanger ??= 'min-h-[36px] px-3 rounded-lg border border-rose-200 bg-rose-50 hover:bg-rose-100 text-rose-700 text-xs font-bold transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-rose-600';
$contentType = (string) ($lesson['content_type'] ?? 'video');
$durationSeconds = (int) ($lesson['duration_seconds'] ?? 0);
?>
<li class="px-4 py-3 flex flex-wrap items-center gap-3 justify-between">
    <div class="flex items-center gap-3 min-w-0">
        <span class="shrink-0 px-2 py-0.5 rounded text-[10px] font-mono font-bold <?= $contentType === 'video' ? 'bg-sky-50 text-sky-700' : 'bg-violet-50 text-violet-700' ?>">
            <?= e(strtoupper($contentType)) ?>
        </span>
        <div class="min-w-0">
            <p class="text-sm font-bold text-slate-900 truncate"><?= (int) ($lesson['lesson_order'] ?? 1) ?>. <?= e($lesson['title'] ?? '') ?></p>
            <p class="text-[11px] text-slate-500 truncate"><?= e($lesson['original_filename'] ?? '') ?><?php if ($durationSeconds > 0): ?> &bull; <?= (int) round($durationSeconds / 60) ?> menit<?php endif; ?></p>
        </div>
    </div>
    <div class="flex items-center gap-2">
        <a href="<?= e(route('lesson.stream', ['course' => $course['id'], 'lesson' => $lesson['id']])) ?>" target="_blank" rel="noopener"
           class="min-h-[36px] inline-flex items-center px-3 rounded-lg border border-slate-200 bg-white hover:bg-slate-50 text-xs font-bold text-slate-700">Pratinjau</a>
        <form method="POST" action="<?= e(route('instructor.lessons.destroy', $lesson['id'])) ?>" onsubmit="return confirm('Hapus materi ini beserta filenya?')">
            <?= csrf_field() ?>
            <?= method_field('DELETE') ?>
            <button type="submit" class="<?= e($btnDanger) ?>">Hapus</button>
        </form>
    </div>
</li>
