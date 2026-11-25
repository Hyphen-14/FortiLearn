<?php \App\Core\View::extend('layouts.app'); ?>
<?php \App\Core\View::section('title', 'Kelola Pengguna'); ?>
<?php \App\Core\View::section('content'); ?>
<?php
$roleLabels = ['student' => 'Student', 'instructor' => 'Instruktur', 'admin' => 'Admin'];
$inputClass = 'w-full min-h-[44px] px-3.5 py-2 rounded-xl border border-slate-300 bg-white text-slate-900 text-sm focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-emerald-600 focus-visible:border-emerald-600';
$userItems = $users['items'] ?? [];
$actor = auth_user();
$currentUserId = auth_id();
$hasActiveFilters = ! empty($filters['q']) || ! empty($filters['role']) || ! empty($filters['state']);
?>
<div class="max-w-6xl mx-auto space-y-6">
    <div class="border-b border-slate-200 pb-5">
        <h1 class="text-2xl font-extrabold text-slate-900 tracking-tight">Kelola Pengguna</h1>
        <p class="text-slate-600 text-sm mt-1">
            Nonaktifkan akun yang disalahgunakan. Akun yang dinonaktifkan langsung keluar dari semua sesi dan tidak bisa login.
            Akun admin tidak bisa diubah dari halaman ini.
        </p>
    </div>

    <form method="GET" action="<?= e(route('admin.users.index')) ?>" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3 items-end">
        <div class="lg:col-span-2">
            <label for="q" class="block text-xs font-bold text-slate-700 mb-1.5">Cari nama atau email</label>
            <input type="search" id="q" name="q" maxlength="100" value="<?= e($filters['q'] ?? '') ?>" placeholder="nama@email.com" class="<?= e($inputClass) ?>">
        </div>
        <div>
            <label for="role" class="block text-xs font-bold text-slate-700 mb-1.5">Peran</label>
            <select id="role" name="role" class="<?= e($inputClass) ?>">
                <option value="">Semua peran</option>
                <?php foreach ($roleLabels as $value => $label): ?>
                    <option value="<?= e($value) ?>" <?= ($filters['role'] ?? '') === $value ? 'selected' : '' ?>><?= e($label) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div>
            <label for="state" class="block text-xs font-bold text-slate-700 mb-1.5">Status</label>
            <select id="state" name="state" class="<?= e($inputClass) ?>">
                <option value="">Semua status</option>
                <option value="active" <?= ($filters['state'] ?? '') === 'active' ? 'selected' : '' ?>>Aktif</option>
                <option value="inactive" <?= ($filters['state'] ?? '') === 'inactive' ? 'selected' : '' ?>>Nonaktif</option>
            </select>
        </div>
        <div class="sm:col-span-2 lg:col-span-4 flex flex-wrap gap-2">
            <button type="submit" class="min-h-[44px] px-5 rounded-xl bg-slate-900 hover:bg-slate-800 text-white text-sm font-bold focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-emerald-600 focus-visible:ring-offset-2">Terapkan filter</button>
            <?php if ($hasActiveFilters): ?>
                <a href="<?= e(route('admin.users.index')) ?>" class="min-h-[44px] inline-flex items-center px-4 rounded-xl border border-slate-300 text-slate-700 text-sm font-bold hover:bg-slate-50 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-emerald-600">Hapus filter</a>
            <?php endif; ?>
        </div>
    </form>

    <div class="bg-white rounded-2xl border border-slate-200/90 shadow-2xs">
        <?php if (empty($userItems)): ?>
            <p class="px-5 py-8 text-sm text-slate-600">Tidak ada pengguna yang cocok dengan filter ini.</p>
        <?php else: ?>
            <div class="relative overflow-x-auto">
                <table class="w-full text-sm">
                    <thead class="text-left text-xs text-slate-600 bg-slate-50">
                        <tr>
                            <th scope="col" class="px-5 py-2 font-bold">Pengguna</th>
                            <th scope="col" class="px-5 py-2 font-bold">Peran</th>
                            <th scope="col" class="px-5 py-2 font-bold">Status</th>
                            <th scope="col" class="px-5 py-2 font-bold">Terdaftar</th>
                            <th scope="col" class="px-5 py-2 font-bold"><span class="sr-only">Aksi</span></th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        <?php foreach ($userItems as $user): ?>
                            <?php
                            $uid = (int) ($user['id'] ?? 0);
                            $uRole = (string) ($user['role'] ?? 'student');
                            $isActive = (bool) ($user['is_active'] ?? false);
                            $canChangeStatus = is_admin($actor)
                                && ! empty($actor['is_active'])
                                && (int) ($actor['id'] ?? 0) !== $uid
                                && $uRole !== 'admin';
                            ?>
                            <tr>
                                <td class="px-5 py-3">
                                    <div class="font-bold text-slate-900"><?= e($user['name'] ?? '') ?></div>
                                    <div class="text-xs text-slate-600 break-all"><?= e($user['email'] ?? '') ?></div>
                                </td>
                                <td class="px-5 py-3 text-slate-700 whitespace-nowrap"><?= e($roleLabels[$uRole] ?? $uRole) ?></td>
                                <td class="px-5 py-3 whitespace-nowrap">
                                    <?php if ($isActive): ?>
                                        <span class="text-emerald-800 font-bold">Aktif</span>
                                    <?php else: ?>
                                        <span class="text-rose-700 font-bold">Nonaktif</span>
                                    <?php endif; ?>
                                </td>
                                <td class="px-5 py-3 text-slate-700 whitespace-nowrap"><?= e(format_date($user['created_at'] ?? null, 'd M Y')) ?></td>
                                <td class="px-5 py-3 text-right whitespace-nowrap">
                                    <?php if ($canChangeStatus): ?>
                                        <form method="POST" action="<?= e($isActive ? route('admin.users.deactivate', $uid) : route('admin.users.activate', $uid)) ?>">
                                            <?= csrf_field() ?>
                                            <?= method_field('PATCH') ?>
                                            <?php if ($isActive): ?>
                                                <button type="submit" class="min-h-[44px] px-4 rounded-xl border border-rose-300 text-rose-700 hover:bg-rose-50 text-xs font-bold focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-rose-600">
                                                    Nonaktifkan<span class="sr-only"> <?= e($user['email'] ?? '') ?></span>
                                                </button>
                                            <?php else: ?>
                                                <button type="submit" class="min-h-[44px] px-4 rounded-xl border border-emerald-300 text-emerald-800 hover:bg-emerald-50 text-xs font-bold focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-emerald-600">
                                                    Aktifkan<span class="sr-only"> <?= e($user['email'] ?? '') ?></span>
                                                </button>
                                            <?php endif; ?>
                                        </form>
                                    <?php else: ?>
                                        <span class="text-xs text-slate-500"><?= $currentUserId !== null && $uid === $currentUserId ? 'Akun Anda' : 'Tidak dapat diubah' ?></span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <div class="px-5 py-3 border-t border-slate-100 empty:hidden"><?= render_pagination($users) ?></div>
        <?php endif; ?>
    </div>
</div>
<?php \App\Core\View::endSection(); ?>
