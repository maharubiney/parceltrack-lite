<?php
declare(strict_types=1);

/* Module 2: Seller registers a parcel. */

require_once __DIR__ . '/auth.php';
require_role('seller');
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/m2_helpers.php';
m2_security_headers();

$sellerId = (int)$_SESSION['user_id'];   // owner always comes from the session, never from the form
$errors   = [];
$values   = ['name' => '', 'phone' => '', 'address' => '', 'weight' => ''];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    m2_csrf_check();
    [$values, $errors] = m2_validate_parcel($_POST);

    if (!$errors) {
        try {
            $pdo->beginTransaction();

            $trackingNo = m2_unique_tracking_no($pdo);

            $parcel = $pdo->prepare(
                'INSERT INTO parcels (tracking_no, recipient_name, recipient_phone, recipient_address, current_status)
                 VALUES (:tracking_no, :name, :phone, :address, :status)'
            );
            $parcel->execute([
                'tracking_no' => $trackingNo,
                'name'        => $values['name'],
                'phone'       => $values['phone'],
                'address'     => $values['address'],
                'status'      => 'Registered',
            ]);
            $parcelId = (int)$pdo->lastInsertId();

            $details = $pdo->prepare('INSERT INTO m2_parcel_details (parcel_id, seller_id, weight_kg) VALUES (:p, :s, :w)');
            $details->execute(['p' => $parcelId, 's' => $sellerId, 'w' => $values['weight']]);

            // Accountability: who changed the status and when (changed_at is set by the database)
            $history = $pdo->prepare('INSERT INTO status_history (parcel_id, status, changed_by) VALUES (:p, :status, :u)');
            $history->execute(['p' => $parcelId, 'status' => 'Registered', 'u' => $sellerId]);

            $pdo->commit();
            m2_audit($pdo, 'PARCEL_REGISTERED', true);

            // Redirect after POST so that refreshing cannot register the parcel twice
            $_SESSION['m2_flash'] = 'Parcel registered. Tracking number: ' . $trackingNo;
            header('Location: seller_parcel.php?id=' . $parcelId);
            exit;
        } catch (Throwable $ex) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('register_parcel: ' . $ex->getMessage());   // details to log only (P4)
            $errors[] = M2_GENERIC_ERROR;
        }
    }
}

m2_page_start('Register Parcel');
?>
<?php if ($errors): ?>
    <div class="bg-red-100 text-red-700 p-3 rounded mb-4 text-sm font-medium">
        <?php foreach ($errors as $error): ?><div><?= m2_e($error) ?></div><?php endforeach; ?>
    </div>
<?php endif; ?>

<p class="text-sm text-slate-600 mb-4">Recipient details are used only to deliver this parcel and are anonymised 12 months after delivery.</p>

<form method="POST" action="register_parcel.php" class="space-y-4 max-w-md">
    <?= m2_csrf_field() ?>
    <div>
        <label for="recipient_name" class="block text-sm font-medium text-slate-700">Recipient Name</label>
        <input type="text" id="recipient_name" name="recipient_name" required minlength="2" maxlength="100"
               value="<?= m2_e($values['name']) ?>" class="w-full mt-1 p-2 border rounded">
    </div>
    <div>
        <label for="recipient_phone" class="block text-sm font-medium text-slate-700">Recipient Phone (e.g. 012-3456789)</label>
        <input type="tel" id="recipient_phone" name="recipient_phone" required maxlength="20"
               value="<?= m2_e($values['phone']) ?>" class="w-full mt-1 p-2 border rounded">
    </div>
    <div>
        <label for="recipient_address" class="block text-sm font-medium text-slate-700">Recipient Address</label>
        <textarea id="recipient_address" name="recipient_address" required minlength="10" maxlength="255" rows="3"
                  class="w-full mt-1 p-2 border rounded"><?= m2_e($values['address']) ?></textarea>
    </div>
    <div>
        <label for="weight_kg" class="block text-sm font-medium text-slate-700">Parcel Weight (kg, max <?= M2_MAX_WEIGHT_KG ?>)</label>
        <input type="number" id="weight_kg" name="weight_kg" required min="0.01" max="<?= M2_MAX_WEIGHT_KG ?>" step="0.01"
               value="<?= m2_e($values['weight']) ?>" class="w-full mt-1 p-2 border rounded">
    </div>
    <button type="submit" class="w-full bg-blue-600 text-white py-2 rounded hover:bg-blue-700 font-semibold">
        Register Parcel
    </button>
</form>
<?php m2_page_end();
