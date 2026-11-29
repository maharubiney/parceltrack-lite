<?php
declare(strict_types=1);
require_once __DIR__ . '/auth.php';
$user = require_role('admin');

$counts = array_fill_keys(PARCEL_STATUSES, 0);
foreach ($pdo->query('SELECT current_status, COUNT(*) AS c FROM parcels GROUP BY current_status') as $r) {
    $counts[$r['current_status']] = (int)$r['c'];
}
$total = array_sum($counts);

// Recent activity shows tracking number, status, who and when. No recipient data (P3).
$recent = $pdo->query(
    'SELECT h.status, h.changed_at, p.tracking_no, u.full_name
       FROM status_history h
       JOIN parcels p ON p.parcel_id = h.parcel_id
       JOIN users   u ON u.user_id   = h.changed_by
      ORDER BY h.history_id DESC LIMIT 10'
)->fetchAll();

page_start('Admin Dashboard');
flash_show();
?>
<h1 class="text-2xl font-bold text-slate-800 mb-1">Admin Dashboard</h1>
<p class="text-slate-600 mb-6">Parcels by status &middot; <?= (int)$total ?> total</p>

<div class="grid grid-cols-2 md:grid-cols-5 gap-3 mb-8">
<?php foreach ($counts as $status => $n): ?>
    <div class="bg-white rounded shadow p-4 text-center">
        <div class="text-3xl font-bold text-slate-800"><?= (int)$n ?></div>
        <div class="mt-1"><?= status_badge($status) ?></div>
    </div>
<?php endforeach; ?>
</div>

<div class="flex gap-3 mb-8">
    <a href="assign_parcel.php" class="bg-blue-600 text-white px-4 py-2 rounded font-semibold hover:bg-blue-700">Assign parcels to riders</a>
    <a href="create_rider.php" class="bg-white border px-4 py-2 rounded font-semibold text-slate-700">Create rider account</a>
</div>

<h2 class="text-lg font-semibold text-slate-800 mb-2">Recent status changes</h2>
<div class="bg-white rounded shadow overflow-x-auto">
<table class="w-full text-sm">
    <thead class="bg-slate-50 text-left text-slate-600"><tr>
        <th class="p-2">Time</th><th class="p-2">Tracking no.</th><th class="p-2">Status</th><th class="p-2">Changed by</th></tr></thead>
    <tbody>
    <?php foreach ($recent as $r): ?>
        <tr class="border-t">
            <td class="p-2"><?= e($r['changed_at']) ?></td>
            <td class="p-2 font-mono"><?= e($r['tracking_no']) ?></td>
            <td class="p-2"><?= status_badge($r['status']) ?></td>
            <td class="p-2"><?= e($r['full_name']) ?></td>
        </tr>
    <?php endforeach; ?>
    <?php if (!$recent): ?><tr><td colspan="4" class="p-3 text-slate-500">No activity yet.</td></tr><?php endif; ?>
    </tbody>
</table>
</div>
<?php page_end();
