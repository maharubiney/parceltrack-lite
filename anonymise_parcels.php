<?php
declare(strict_types=1);

/*
 * Module 2: Policy P3 - anonymise recipient data 12 months after delivery.
 * Admin only. The host has no scheduler, so an admin runs this from the dashboard.
 */

require_once __DIR__ . '/auth.php';
require_role('admin');
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/m2_helpers.php';
m2_security_headers();

// A parcel is due when it is Delivered, the delivery is at least 12 months old,
// and it still holds recipient data.
$dueWhere = "current_status = 'Delivered'
    AND parcel_id IN (SELECT parcel_id FROM status_history WHERE status = 'Delivered' AND changed_at <= :cutoff)
    AND (recipient_name <> :m1 OR recipient_phone <> '' OR recipient_address <> :m2)";

$dueParams = [
    'cutoff' => (new DateTimeImmutable('-12 months'))->format('Y-m-d H:i:s'),
    'm1'     => M2_ANONYMISED,
    'm2'     => M2_ANONYMISED,
];

$message = '';
$error   = '';
$due     = 0;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    m2_csrf_check();
}

try {
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $update = $pdo->prepare(
            "UPDATE parcels SET recipient_name = :n, recipient_phone = '', recipient_address = :a WHERE $dueWhere"
        );
        $update->execute($dueParams + ['n' => M2_ANONYMISED, 'a' => M2_ANONYMISED]);
        $message = $update->rowCount() . ' parcel(s) anonymised.';
        m2_audit($pdo, 'DATA_ANONYMISED', true);
    }

    $count = $pdo->prepare("SELECT COUNT(*) FROM parcels WHERE $dueWhere");
    $count->execute($dueParams);
    $due = (int)$count->fetchColumn();
} catch (Throwable $ex) {
    error_log('anonymise_parcels: ' . $ex->getMessage());
    $error = M2_GENERIC_ERROR;
}

m2_page_start('Anonymise Old Parcel Data');
?>
<?php if ($error): ?>
    <div class="bg-red-100 text-red-700 p-3 rounded mb-4 text-sm font-medium"><?= m2_e($error) ?></div>
<?php endif; ?>
<?php if ($message): ?>
    <div class="bg-green-100 text-green-700 p-3 rounded mb-4 text-sm font-medium"><?= m2_e($message) ?></div>
<?php endif; ?>

<p class="text-sm text-slate-600 mb-4">
    Removes the recipient name, phone number and address of parcels delivered more than 12 months ago.
    Tracking numbers and status history are kept. This cannot be undone.
</p>

<?php if (!$error): ?>
    <p class="mb-4 font-medium text-slate-800">Parcels due now: <?= $due ?></p>
    <?php if ($due > 0): ?>
        <form method="POST" action="anonymise_parcels.php">
            <?= m2_csrf_field() ?>
            <button type="submit" class="bg-red-600 text-white px-4 py-2 rounded hover:bg-red-700 font-semibold">
                Anonymise <?= $due ?> parcel(s)
            </button>
        </form>
    <?php endif; ?>
<?php endif; ?>
<?php m2_page_end();
