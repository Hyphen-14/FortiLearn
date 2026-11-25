<?php \App\Core\View::extend('layouts.app'); ?>
<?php \App\Core\View::section('title', 'Audit Log'); ?>
<?php \App\Core\View::section('content'); ?>
<?php
$inputClass = 'w-full min-h-[44px] px-3.5 py-2 rounded-xl border border-slate-300 bg-white text-slate-900 text-sm focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-emerald-600 focus-visible:border-emerald-600';
$logItems = $logs['items'] ?? [];
?>
<div class="max-w-6xl mx-auto space-y-6">
    <div class="border-b border-slate-200 pb-5">
        <h1 class="text-2xl font-extrabold text-slate-900 tracking-tight">Audit Log</h1>
        <p class="text-slate-600 text-sm mt-1">Catatan login, akses yang ditolak, upload yang diblokir, dan tindakan admin. Hanya bisa dibaca, tidak bisa diubah dari aplikasi.</p>
    </div>

    <form method="GET" action="<?= e(route('admin.audit-logs.index')) ?>" class="flex flex-col sm:flex-row sm:items-end gap-3">
        <div class="sm:w-80">
            <label for="event" class="block text-xs font-bold text-slate-700 mb-1.5">Jenis event</label>
            <select id="event" name="event" class="<?= e($inputClass) ?>">
                <option value="">Semua event</option>
                <?php foreach ($eventTypes as $type): ?>
                    <option value="<?= e($type) ?>" <?= ($filters['event'] ?? '') === $type ? 'selected' : '' ?>><?= e($type) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <label class="inline-flex items-center gap-2 min-h-[44px] text-sm text-slate-700 font-medium">
            <input type="checkbox" name="security" value="1" <?= ! empty($filters['security']) ? 'checked' : '' ?> class="w-4 h-4 rounded border-slate-300 text-emerald-600 focus:ring-emerald-600">
            Hanya event keamanan
        </label>
        <button type="submit" class="min-h-[44px] px-5 rounded-xl bg-slate-900 hover:bg-slate-800 text-white text-sm font-bold focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-emerald-600 focus-visible:ring-offset-2">Terapkan filter</button>
    </form>

    <div class="bg-white rounded-2xl border border-slate-200/90 shadow-2xs">
        <?php if (empty($logItems)): ?>
            <p class="px-5 py-8 text-sm text-slate-600">Tidak ada event yang cocok dengan filter ini.</p>
        <?php else: ?>
            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead class="text-left text-xs text-slate-600 bg-slate-50">
                        <tr>
                            <th scope="col" class="px-5 py-2 font-bold">Waktu</th>
                            <th scope="col" class="px-5 py-2 font-bold">Event</th>
                            <th scope="col" class="px-5 py-2 font-bold">Pelaku</th>
                            <th scope="col" class="px-5 py-2 font-bold">IP</th>
                            <th scope="col" class="px-5 py-2 font-bold">Detail</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 align-top">
                        <?php foreach ($logItems as $log): ?>
                            <?php
                            $rawPayload = $log['payload'] ?? null;
                            $payloadText = '';
                            if (is_array($rawPayload)) {
                                if (! empty($rawPayload)) {
                                    $payloadText = (string) json_encode($rawPayload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                                }
                            } elseif (is_string($rawPayload)) {
                                $trimmedPayload = trim($rawPayload);
                                if ($trimmedPayload !== '' && $trimmedPayload !== '{}' && $trimmedPayload !== '[]' && $trimmedPayload !== 'null') {
                                    $payloadText = $trimmedPayload;
                                }
                            }
                            ?>
                            <tr>
                                <td class="px-5 py-2 whitespace-nowrap text-slate-700"><?= e(format_date($log['created_at'] ?? null, 'd M Y H:i:s')) ?></td>
                                <td class="px-5 py-2 font-mono text-xs text-slate-900 whitespace-nowrap"><?= e($log['event_type'] ?? '') ?></td>
                                <td class="px-5 py-2 text-slate-700 break-all"><?= e(! empty($log['user_email']) ? $log['user_email'] : 'Tamu') ?></td>
                                <td class="px-5 py-2 font-mono text-xs text-slate-700 whitespace-nowrap"><?= e($log['ip_address'] ?? '') ?></td>
                                <td class="px-5 py-2 min-w-[16rem]">
                                    <?php if ($payloadText !== ''): ?>
                                        <code class="block font-mono text-[11px] text-slate-700 break-all"><?= e($payloadText) ?></code>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <div class="px-5 py-3 border-t border-slate-100 empty:hidden"><?= render_pagination($logs) ?></div>
        <?php endif; ?>
    </div>
</div>
<?php \App\Core\View::endSection(); ?>
