<?php
declare(strict_types=1);
require_once __DIR__ . '/auth.php';
$user = require_role('admin');

$counts = array_fill_keys(PARCEL_STATUSES, 0);
foreach ($pdo->query('SELECT current_status, COUNT(*) AS c FROM parcels GROUP BY current_status') as $r) {
    if (isset($counts[$r['current_status']])) {
        $counts[$r['current_status']] = (int)$r['c'];
    }
}
$total    = array_sum($counts);
$max      = max(1, max($counts));   // longest bar in the chart
$finished = $counts['Delivered'] + $counts['Failed'];
$success  = $finished > 0 ? (int)round($counts['Delivered'] * 100 / $finished) : null;
$riders   = (int)$pdo->query("SELECT COUNT(*) FROM users WHERE role = 'rider' AND is_active = 1")->fetchColumn();

// Recent activity shows tracking number, status, who and when. No recipient data (P3).
$recent = $pdo->query(
    'SELECT h.status, h.changed_at, p.tracking_no, u.full_name, u.role
       FROM status_history h
       JOIN parcels p ON p.parcel_id = h.parcel_id
       JOIN users   u ON u.user_id   = h.changed_by
      ORDER BY h.history_id DESC LIMIT 10'
)->fetchAll();

// CSS class per status, for the coloured marker on each card
$tone = [
    'Registered'       => 'registered',
    'Assigned'         => 'assigned',
    'Out for Delivery' => 'out',
    'Delivered'        => 'delivered',
    'Failed'           => 'failed',
];

page_start('Admin Dashboard');
flash_show();
?>
<section class="stats" aria-label="Parcel totals">
    <div class="stat total">
        <span class="stat-label">Total parcels</span>
        <span class="stat-value"><?= (int)$total ?></span>
    </div>
    <?php foreach ($counts as $status => $n): ?>
    <div class="stat <?= $tone[$status] ?>">
        <span class="stat-label"><?= e($status) ?></span>
        <span class="stat-value"><?= (int)$n ?></span>
    </div>
    <?php endforeach; ?>
</section>

<div class="columns">
    <section class="panel">
        <h2>Parcels by status</h2>
        <?php foreach ($counts as $status => $n): $share = $total > 0 ? (int)round($n * 100 / $total) : 0; ?>
        <div class="bar-row" title="<?= e($status) ?>: <?= (int)$n ?> of <?= (int)$total ?> (<?= $share ?>%)">
            <span class="bar-label"><?= e($status) ?></span>
            <span class="bar-track"><?php if ($n > 0): ?><span class="bar" style="width: <?= round($n * 100 / $max, 1) ?>%"></span><?php endif; ?></span>
            <span class="bar-value"><?= (int)$n ?></span>
        </div>
        <?php endforeach; ?>
    </section>

    <section class="panel">
        <h2>Quick summary</h2>
        <dl class="facts">
            <div><dt>Waiting for a rider</dt><dd><?= (int)$counts['Registered'] ?></dd></div>
            <div><dt>Active riders</dt><dd><?= $riders ?></dd></div>
            <div><dt>Delivery success rate</dt><dd><?= $success === null ? '—' : $success . '%' ?></dd></div>
        </dl>
        <a class="button" href="assign_parcel.php">Assign parcels</a>
        <a class="button secondary" href="create_rider.php">Create rider account</a>
    </section>
</div>

<section class="panel">
    <h2>Recent status changes</h2>
    <div class="table-wrap">
    <table class="activity">
        <thead><tr><th>Time</th><th>Tracking no.</th><th>Status</th><th>Changed by</th></tr></thead>
        <tbody>
        <?php foreach ($recent as $r): ?>
            <tr>
                <td><?= e($r['changed_at']) ?></td>
                <td class="mono"><?= e($r['tracking_no']) ?></td>
                <td><span class="pill <?= $tone[$r['status']] ?? '' ?>"><?= e($r['status']) ?></span></td>
                <td><?= e($r['full_name']) ?> <span class="muted">(<?= e($r['role']) ?>)</span></td>
            </tr>
        <?php endforeach; ?>
        <?php if (!$recent): ?><tr><td colspan="4" class="muted">No activity yet.</td></tr><?php endif; ?>
        </tbody>
    </table>
    </div>
</section>
<?php page_end();
