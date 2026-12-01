<?php
declare(strict_types=1);
require_once __DIR__ . '/auth.php';
$user = require_role('admin');
$adminId = (int)$user['user_id'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $parcelId = (int)($_POST['parcel_id'] ?? 0);
    $riderId  = (int)($_POST['rider_id'] ?? 0);
    try {
        $pdo->beginTransaction();

        // Rider must exist, be a rider, and be active (P1)
        $r = $pdo->prepare("SELECT user_id FROM users WHERE user_id = :id AND role = 'rider' AND is_active = 1 LIMIT 1");
        $r->execute(['id' => $riderId]);
        if (!$r->fetch()) {
            throw new UserError('Please choose a valid, active rider.');
        }

        // Lock the parcel; Registered, Assigned and Failed parcels can be (re)assigned
        $p = $pdo->prepare('SELECT current_status, assigned_rider_id, recipient_phone FROM parcels WHERE parcel_id = :id FOR UPDATE');
        $p->execute(['id' => $parcelId]);
        $row = $p->fetch();
        if (!$row || $row['recipient_phone'] === '' || !in_array($row['current_status'], ['Registered', 'Assigned', 'Failed'], true)) {
            throw new UserError('This parcel cannot be assigned in its current status.');
        }
        // Avoids a duplicate "Assigned" line on the public tracking page
        if ($row['current_status'] === 'Assigned' && (int)$row['assigned_rider_id'] === $riderId) {
            throw new UserError('This parcel is already assigned to that rider.');
        }

        $u = $pdo->prepare("UPDATE parcels SET assigned_rider_id = :r, current_status = 'Assigned' WHERE parcel_id = :p");
        $u->execute(['r' => $riderId, 'p' => $parcelId]);

        $h = $pdo->prepare("INSERT INTO status_history (parcel_id, status, changed_by) VALUES (:p, 'Assigned', :u)");
        $h->execute(['p' => $parcelId, 'u' => $adminId]);

        $pdo->commit();
        log_action('PARCEL_ASSIGNED', "parcel $parcelId -> rider $riderId");
        flash_set('ok', 'Parcel assigned successfully.');
    } catch (UserError $ex) {
        if ($pdo->inTransaction()) { $pdo->rollBack(); }
        flash_set('err', $ex->getMessage());
    } catch (Throwable $ex) {
        if ($pdo->inTransaction()) { $pdo->rollBack(); }
        error_log('assign_parcel: ' . $ex->getMessage());   // details to log only (P4)
        flash_set('err', 'A system error occurred. Please try again later.');
    }
    header('Location: assign_parcel.php' . (isset($_POST['page']) ? '?page=' . (int)$_POST['page'] : ''));
    exit;
}

$perPage = 25;
$page    = max(1, (int)($_GET['page'] ?? 1));
$total   = (int)$pdo->query("SELECT COUNT(*) FROM parcels WHERE current_status IN ('Registered','Assigned','Failed') AND recipient_phone <> ''")->fetchColumn();
$pages   = max(1, (int)ceil($total / $perPage));
$page    = min($page, $pages);

$q = $pdo->prepare(
    "SELECT p.parcel_id, p.tracking_no, p.recipient_name, p.recipient_address, p.current_status,
            p.assigned_rider_id, u.full_name AS rider_name, d.weight_kg, s.full_name AS seller_name
       FROM parcels p
       LEFT JOIN users u             ON u.user_id   = p.assigned_rider_id
       LEFT JOIN m2_parcel_details d ON d.parcel_id = p.parcel_id
       LEFT JOIN users s             ON s.user_id   = d.seller_id
      WHERE p.current_status IN ('Registered','Assigned','Failed') AND p.recipient_phone <> ''
      ORDER BY p.parcel_id DESC LIMIT :lim OFFSET :off"
);
$q->bindValue(':lim', $perPage, PDO::PARAM_INT);
$q->bindValue(':off', ($page - 1) * $perPage, PDO::PARAM_INT);
$q->execute();
$parcels = $q->fetchAll();

$riders = $pdo->query("SELECT user_id, full_name FROM users WHERE role = 'rider' AND is_active = 1 ORDER BY full_name")->fetchAll();

page_start('Assign Parcels');
flash_show();
?>
<p class="text-slate-600 mb-4">Parcels registered by sellers that are waiting for a rider, not yet picked up, or failed and waiting for another attempt.</p>
<?php if (!$riders): ?>
    <div class="bg-amber-100 text-amber-800 p-3 rounded mb-4 text-sm">No active riders yet. <a class="underline" href="create_rider.php">Create a rider account</a> first.</div>
<?php endif; ?>
<div class="bg-white rounded shadow overflow-x-auto">
<table class="w-full text-sm">
    <thead class="bg-slate-50 text-left text-slate-600"><tr>
        <th class="p-2">Tracking no.</th><th class="p-2">Seller</th><th class="p-2">Recipient</th><th class="p-2">Address</th><th class="p-2">Weight</th>
        <th class="p-2">Status</th><th class="p-2">Current rider</th><th class="p-2">Assign to</th></tr></thead>
    <tbody>
    <?php foreach ($parcels as $p): ?>
        <tr class="border-t align-top">
            <td class="p-2 font-mono"><?= e($p['tracking_no']) ?></td>
            <td class="p-2"><?= e($p['seller_name'] ?? '—') ?></td>
            <td class="p-2"><?= e($p['recipient_name']) ?></td>
            <td class="p-2"><?= e($p['recipient_address']) ?></td>
            <td class="p-2 whitespace-nowrap"><?= $p['weight_kg'] !== null ? e((string)$p['weight_kg']) . ' kg' : '—' ?></td>
            <td class="p-2"><?= status_badge($p['current_status']) ?></td>
            <td class="p-2"><?= e($p['rider_name'] ?? '—') ?></td>
            <td class="p-2">
                <form method="POST" action="assign_parcel.php" class="flex gap-2">
                    <?= csrf_field() ?>
                    <input type="hidden" name="parcel_id" value="<?= (int)$p['parcel_id'] ?>">
                    <input type="hidden" name="page" value="<?= (int)$page ?>">
                    <select name="rider_id" required class="border rounded p-1">
                        <option value="">Select rider</option>
                        <?php foreach ($riders as $r): ?>
                            <option value="<?= (int)$r['user_id'] ?>" <?= (int)$p['assigned_rider_id'] === (int)$r['user_id'] ? 'selected' : '' ?>><?= e($r['full_name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <button class="bg-blue-600 text-white px-3 rounded hover:bg-blue-700">Assign</button>
                </form>
            </td>
        </tr>
    <?php endforeach; ?>
    <?php if (!$parcels): ?><tr><td colspan="8" class="p-3 text-slate-500">No parcels waiting for assignment.</td></tr><?php endif; ?>
    </tbody>
</table>
</div>
<div class="flex justify-between mt-3 text-sm">
    <span class="text-slate-600">Page <?= (int)$page ?> of <?= (int)$pages ?> &middot; <?= (int)$total ?> parcels</span>
    <span class="space-x-3">
        <?php if ($page > 1): ?><a class="text-blue-600 underline" href="?page=<?= (int)$page - 1 ?>">&larr; Previous</a><?php endif; ?>
        <?php if ($page < $pages): ?><a class="text-blue-600 underline" href="?page=<?= (int)$page + 1 ?>">Next &rarr;</a><?php endif; ?>
    </span>
</div>
<?php page_end();