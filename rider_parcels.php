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

function parcel_cards(array $rows): void
{
    foreach ($rows as $p): ?>
        <a href="rider_update.php?id=<?= (int)$p['parcel_id'] ?>" class="block bg-white rounded shadow p-4 mb-3 hover:bg-slate-50">
            <div class="flex justify-between items-start">
                <span class="font-mono font-semibold"><?= e($p['tracking_no']) ?></span>
                <?= status_badge($p['current_status']) ?>
            </div>
            <div class="mt-2 text-sm text-slate-700"><?= e($p['recipient_name']) ?> &middot; <?= e($p['recipient_phone']) ?></div>
            <div class="text-sm text-slate-600"><?= e($p['recipient_address']) ?></div>
            <?php if ($p['weight_kg'] !== null): ?><div class="text-xs text-slate-500 mt-1"><?= e((string)$p['weight_kg']) ?> kg</div><?php endif; ?>
        </a>
    <?php endforeach;
}

page_start('My Parcels');
flash_show();
?>
<h1 class="text-2xl font-bold text-slate-800 mb-4">My Assigned Parcels</h1>

<h2 class="font-semibold text-slate-700 mb-2">To deliver (<?= count($active) ?>)</h2>
<?php parcel_cards($active); ?>
<?php if (!$active): ?><p class="text-slate-500 text-sm mb-4">Nothing assigned to you right now.</p><?php endif; ?>

<h2 class="font-semibold text-slate-700 mt-6 mb-2">Completed (<?= count($done) ?>)</h2>
<?php parcel_cards($done); ?>
<?php page_end();
