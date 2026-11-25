<?php \App\Core\View::extend('layouts.instructor'); ?>
<?php \App\Core\View::section('title', 'Ulasan Siswa'); ?>
<?php \App\Core\View::section('content'); ?>
<?php
$stars = static function (int|float $n): string {
    $clamped = max(0, min(5, (int) $n));

    return str_repeat('★', $clamped) . str_repeat('☆', 5 - $clamped);
};
$reviewItems = $reviews['items'] ?? [];
$totalCount = (int) ($count ?? 0);
?>
<div class="max-w-5xl mx-auto space-y-6">
    <div class="border-b border-slate-200 pb-5">
        <span class="text-xs font-mono font-bold uppercase tracking-wider text-emerald-700 block mb-1">Ulasan Siswa</span>
        <h1 class="text-2xl font-extrabold text-slate-900 tracking-tight">Apa kata siswa Anda</h1>
    </div>

    <div class="grid grid-cols-1 md:grid-cols-3 gap-6">
        <section aria-label="Ringkasan rating" class="bg-white rounded-2xl border border-slate-200 p-6 space-y-4">
            <div class="text-center">
                <span class="block text-5xl font-mono font-extrabold text-slate-900 tabular-nums"><?= ($average ?? null) !== null ? e(number_format((float) $average, 1)) : '—' ?></span>
                <span class="text-amber-500 tracking-wide"><?= e($stars(round((float) ($average ?? 0)))) ?></span>
                <span class="block text-xs text-slate-500 mt-1"><?= $totalCount ?> ulasan</span>
            </div>
            <div class="space-y-1.5">
                <?php foreach ($distribution as $star => $total): ?>
                    <?php
                    $starNum = (int) $star;
                    $starTotal = (int) $total;
                    $pct = $totalCount > 0 ? ($starTotal / $totalCount * 100) : 0;
                    ?>
                    <div class="flex items-center gap-2 text-xs">
                        <span class="w-6 font-mono text-slate-600"><?= $starNum ?>★</span>
                        <div class="flex-grow h-2 rounded-full bg-slate-100 overflow-hidden"><div class="h-full bg-amber-400" style="width: <?= e((string) $pct) ?>%"></div></div>
                        <span class="w-6 text-right font-mono text-slate-500 tabular-nums"><?= $starTotal ?></span>
                    </div>
                <?php endforeach; ?>
            </div>

            <form method="GET" action="<?= e(route('instructor.reviews.index')) ?>" class="pt-2">
                <label for="course-filter" class="text-xs font-bold text-slate-600 block mb-1">Filter kursus</label>
                <select id="course-filter" name="course" onchange="this.form.submit()"
                        class="w-full min-h-[44px] rounded-xl border border-slate-300 bg-white px-3 text-sm focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-emerald-600">
                    <option value="">Semua kursus</option>
                    <?php foreach ($courses as $c): ?>
                        <?php
                        $cid = (int) $c['id'];
                        $isSelected = $selected !== null && (int) ($selected['id'] ?? 0) === $cid;
                        ?>
                        <option value="<?= $cid ?>" <?= $isSelected ? 'selected' : '' ?>><?= e($c['title'] ?? '') ?> (<?= (int) ($c['reviews_count'] ?? 0) ?>)</option>
                    <?php endforeach; ?>
                </select>
                <noscript><button class="mt-2 px-3 py-2 text-xs font-bold bg-slate-900 text-white rounded-lg">Terapkan</button></noscript>
            </form>
        </section>

        <section aria-label="Daftar ulasan" class="md:col-span-2 bg-white rounded-2xl border border-slate-200 p-6">
            <?php if (empty($reviewItems)): ?>
                <p class="py-10 text-center text-sm text-slate-500">Belum ada ulasan<?= $selected !== null ? ' untuk kursus ini' : '' ?>.</p>
            <?php else: ?>
                <?php foreach ($reviewItems as $idx => $r): ?>
                    <?php $ratingVal = (int) ($r['rating'] ?? 0); ?>
                    <article class="py-4 <?= $idx > 0 ? 'border-t border-slate-100' : '' ?>">
                        <div class="flex flex-wrap items-center gap-x-3 gap-y-1">
                            <span class="text-amber-500 tracking-wide" aria-label="<?= $ratingVal ?> dari 5 bintang"><?= e($stars($ratingVal)) ?></span>
                            <span class="text-sm font-bold text-slate-900"><?= e($r['user_name'] ?? 'Siswa') ?></span>
                            <span class="text-[11px] font-mono text-slate-400 ml-auto"><?= e(format_date($r['created_at'] ?? null, 'd M Y')) ?></span>
                        </div>
                        <span class="text-xs text-emerald-700 font-semibold"><?= e($r['course_title'] ?? '-') ?></span>
                        <?php if (! empty($r['comment'])): ?>
                            <p class="text-sm text-slate-700 mt-2 whitespace-pre-line"><?= e($r['comment']) ?></p>
                        <?php else: ?>
                            <p class="text-xs text-slate-400 mt-2 italic">Hanya memberi rating.</p>
                        <?php endif; ?>
                    </article>
                <?php endforeach; ?>
                <div class="pt-2 empty:hidden"><?= render_pagination($reviews) ?></div>
            <?php endif; ?>
        </section>
    </div>
</div>
<?php \App\Core\View::endSection(); ?>
