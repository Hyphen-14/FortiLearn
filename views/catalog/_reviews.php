<?php
$stars = static function (int $n): string {
    $clamped = max(0, min(5, $n));

    return str_repeat('★', $clamped) . str_repeat('☆', 5 - $clamped);
};

$reviewsList = is_array($reviews ?? null) ? $reviews : [];
$totalRatings = (int) ($ratingCount ?? count($reviewsList));
$avgRating = $ratingAvg !== null ? (float) $ratingAvg : null;
$userReview = is_array($myReview ?? null) ? $myReview : null;
$canWrite = auth_check() && is_student() && ! empty($isEnrolled);
$selectedRating = old('rating', $userReview['rating'] ?? null);
?>
<section id="reviews" aria-labelledby="reviews-heading" class="bg-white rounded-2xl border border-slate-200/90 p-6 md:p-8 shadow-2xs mt-6 scroll-mt-24">
    <div class="flex flex-wrap items-end justify-between gap-3 mb-5">
        <div>
            <h2 id="reviews-heading" class="text-lg font-extrabold text-slate-900">Ulasan Siswa</h2>
            <p class="text-xs text-slate-500 mt-0.5">Hanya siswa yang sudah membeli kelas ini yang dapat memberi ulasan.</p>
        </div>
        <div class="text-right">
            <span class="text-2xl font-mono font-extrabold text-slate-900 tabular-nums"><?= e($totalRatings > 0 && $avgRating !== null ? number_format($avgRating, 1) : '—') ?></span>
            <span class="text-amber-500"><?= e($stars((int) round($avgRating ?? 0))) ?></span>
            <span class="block text-[11px] text-slate-500"><?= e($totalRatings) ?> ulasan</span>
        </div>
    </div>

    <?php if ($canWrite): ?>
        <form method="POST" action="<?= e(route('reviews.store', $course['id'])) ?>" class="mb-6 p-4 rounded-xl bg-slate-50 border border-slate-200 space-y-3">
            <?= csrf_field() ?>
            <fieldset>
                <legend class="text-sm font-bold text-slate-900 mb-1"><?= e($userReview !== null ? 'Ubah ulasan Anda' : 'Tulis ulasan Anda') ?></legend>
                <div class="flex items-center gap-4 flex-wrap">
                    <?php for ($i = 5; $i >= 1; $i--): ?>
                        <label class="inline-flex items-center gap-1.5 text-sm cursor-pointer">
                            <input type="radio"
                                   name="rating"
                                   value="<?= e($i) ?>"
                                   required
                                   <?= ((string) $selectedRating === (string) $i) ? 'checked' : '' ?>
                                   class="accent-emerald-600">
                            <span class="text-amber-500"><?= e($i) ?>★</span>
                        </label>
                    <?php endfor; ?>
                </div>
            </fieldset>
            <div>
                <label for="review-comment" class="sr-only">Komentar</label>
                <textarea id="review-comment"
                          name="comment"
                          rows="3"
                          maxlength="1000"
                          placeholder="Ceritakan pengalaman belajar Anda (opsional)"
                          class="w-full rounded-xl border border-slate-300 bg-white px-3.5 py-2 text-sm focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-emerald-600"><?= e(old('comment', $userReview['comment'] ?? '')) ?></textarea>
            </div>
            <div class="flex items-center gap-3">
                <button type="submit" class="min-h-[44px] px-5 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-sm font-bold transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-emerald-600 focus-visible:ring-offset-2">
                    <?= e($userReview !== null ? 'Perbarui Ulasan' : 'Kirim Ulasan') ?>
                </button>
            </div>
        </form>
        <?php if ($userReview !== null): ?>
            <form method="POST" action="<?= e(route('reviews.destroy', $course['id'])) ?>" class="-mt-4 mb-6">
                <?= csrf_field() ?>
                <?= method_field('DELETE') ?>
                <button type="submit" class="text-xs font-bold text-rose-600 hover:underline">Hapus ulasan saya</button>
            </form>
        <?php endif; ?>
    <?php endif; ?>

    <?php if (! empty($reviewsList)): ?>
        <?php foreach ($reviewsList as $idx => $r): ?>
            <?php $rRating = (int) ($r['rating'] ?? 5); ?>
            <article class="py-4 <?= $idx > 0 ? 'border-t border-slate-100' : '' ?>">
                <div class="flex flex-wrap items-center gap-x-3 gap-y-1">
                    <span class="text-amber-500 tracking-wide" aria-label="<?= e($rRating) ?> dari 5 bintang"><?= e($stars($rRating)) ?></span>
                    <span class="text-sm font-bold text-slate-900"><?= e($r['user_name'] ?? 'Siswa') ?></span>
                    <span class="text-[11px] font-mono text-slate-400 ml-auto"><?= e(format_date($r['created_at'] ?? null, 'd M Y')) ?></span>
                </div>
                <?php if (! empty($r['comment'])): ?>
                    <p class="text-sm text-slate-700 mt-1.5 whitespace-pre-line"><?= e($r['comment']) ?></p>
                <?php endif; ?>
            </article>
        <?php endforeach; ?>
    <?php else: ?>
        <p class="py-6 text-center text-sm text-slate-500">Belum ada ulasan. Jadilah yang pertama setelah menyelesaikan kelas ini.</p>
    <?php endif; ?>
</section>
