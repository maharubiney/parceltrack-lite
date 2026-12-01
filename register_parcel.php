<?php
declare(strict_types=1);
require_once __DIR__ . '/auth.php';
$user = require_role('rider');

// The rider id comes from the verified session, never from the URL (P1 / least privilege)
$s = $pdo->prepare(
    'SELECT p.parcel_id, p.tracking_no, p.recipient_name, p.recipient_phone, p.recipient_address, p.current_status,
            d.weight_kg
       FROM parcels p LEFT JOIN m2_parcel_details d ON d.parcel_id = p.parcel_id
      WHERE p.assigned_rider_id = :rid
      ORDER BY p.parcel_id DESC LIMIT 200'
);
$s->execute(['rid' => (int)$user['user_id']]);
$all = $s->fetchAll();

$active = array_filter($all, fn($p) => !in_array($p['current_status'], FINAL_STATUSES, true));
$done   = array_filter($all, fn($p) => in_array($p['current_status'], FINAL_STATUSES, true));

// Totals for the summary cards (counted in the database, so the list limit does not affect them)
$counts = array_fill_keys(PARCEL_STATUSES, 0);
$c = $pdo->prepare('SELECT current_status, COUNT(*) AS c FROM parcels WHERE assigned_rider_id = :rid GROUP BY current_status');
$c->execute(['rid' => (int)$user['user_id']]);
foreach ($c as $r) {
    $counts[$r['current_status']] = (int)$r['c'];
}
$cards = [   // label => [status, CSS class for the coloured top border]
    'To pick up'       => ['Assigned', 'assigned'],
    'Out for delivery' => ['Out for Delivery', 'out'],
    'Failed, retry'    => ['Failed', 'failed'],
    'Delivered'        => ['Delivered', 'delivered'],
];

function parcel_cards(array $rows): void
{
    echo '<div class="parcel-grid">';
    foreach ($rows as $p): ?>
        <a href="rider_update.php?id=<?= (int)$p['parcel_id'] ?>" class="parcel-card">
            <span class="parcel-head">
                <span class="mono"><?= e($p['tracking_no']) ?></span>
                <?= status_badge($p['current_status']) ?>
            </span>
            <strong><?= e($p['recipient_name']) ?></strong>
            <span><?= e($p['recipient_address']) ?></span>
            <span class="muted"><?= e($p['recipient_phone']) ?><?= $p['weight_kg'] !== null ? ' &middot; ' . e((string)$p['weight_kg']) . ' kg' : '' ?></span>
            <span class="parcel-action"><?= in_array($p['current_status'], FINAL_STATUSES, true) ? 'View details' : 'Update status' ?></span>
        </a>
    <?php endforeach;
    echo '</div>';
}

page_start('My Parcels');
flash_show();
?>
<section class="stats four" aria-label="My parcel totals">
    <?php foreach ($cards as $label => [$status, $tone]): ?>
    <div class="stat <?= $tone ?>">
        <span class="stat-label"><?= e($label) ?></span>
        <span class="stat-value"><?= (int)$counts[$status] ?></span>
    </div>
    <?php endforeach; ?>
</section>

<h2 class="section-title">To deliver (<?= count($active) ?>)</h2>
<?php parcel_cards($active); ?>
<?php if (!$active): ?><p class="muted">Nothing assigned to you right now.</p><?php endif; ?>

<h2 class="section-title">Completed (<?= count($done) ?>)</h2>
<?php parcel_cards($done); ?>
<?php if (!$done): ?><p class="muted">No deliveries completed yet.</p><?php endif; ?>
<?php page_end();