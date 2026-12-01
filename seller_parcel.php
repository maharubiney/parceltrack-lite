<?php
declare(strict_types=1);

/* Module 2: Seller views one of their own parcels, with a server-side ownership check. */

require_once __DIR__ . '/auth.php';
require_role('seller');
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/m2_helpers.php';
m2_security_headers();

$sellerId = (int)$_SESSION['user_id'];
$id       = m2_input($_GET, 'id');
$parcelId = preg_match('/\A[0-9]{1,9}\z/', $id) ? (int)$id : 0;

$parcel  = null;
$history = [];
$error   = '';

try {
    $stmt = $pdo->prepare(
        'SELECT p.parcel_id, p.tracking_no, p.recipient_name, p.recipient_phone, p.recipient_address,
                p.current_status, d.weight_kg
           FROM parcels p JOIN m2_parcel_details d ON d.parcel_id = p.parcel_id
          WHERE p.parcel_id = :p AND d.seller_id = :s
          LIMIT 1'
    );
    $stmt->execute(['p' => $parcelId, 's' => $sellerId]);
    $parcel = $stmt->fetch() ?: null;

    if ($parcel) {
        $h = $pdo->prepare('SELECT status, changed_at FROM status_history WHERE parcel_id = :p ORDER BY history_id');
        $h->execute(['p' => $parcelId]);
        $history = $h->fetchAll();
    } else {
        // Same answer whether the parcel does not exist or belongs to another seller
        m2_audit($pdo, 'ACCESS_DENIED', false);
        http_response_code(404);
        $error = 'Parcel not found.';
    }
} catch (Throwable $ex) {
    error_log('seller_parcel: ' . $ex->getMessage());
    http_response_code(500);
    $parcel = null;
    $error  = M2_GENERIC_ERROR;
}

$flash = (string)($_SESSION['m2_flash'] ?? '');
unset($_SESSION['m2_flash']);

m2_page_start('Parcel Details');
?>
<?php if ($flash): ?>
    <div class="bg-green-100 text-green-700 p-3 rounded mb-4 text-sm font-medium"><?= m2_e($flash) ?></div>
<?php endif; ?>
<?php if ($error): ?>
    <div class="bg-red-100 text-red-700 p-3 rounded mb-4 text-sm font-medium"><?= m2_e($error) ?></div>
<?php endif; ?>

<?php if ($parcel): ?>
    <dl class="grid grid-cols-3 gap-2 text-sm mb-6">
        <dt class="text-slate-500">Tracking number</dt><dd class="col-span-2 font-mono font-semibold"><?= m2_e($parcel['tracking_no']) ?></dd>
        <dt class="text-slate-500">Status</dt><dd class="col-span-2"><?= m2_e($parcel['current_status']) ?></dd>
        <dt class="text-slate-500">Recipient</dt><dd class="col-span-2 break-words"><?= m2_e($parcel['recipient_name']) ?></dd>
        <dt class="text-slate-500">Phone</dt><dd class="col-span-2"><?= m2_e($parcel['recipient_phone']) ?></dd>
        <dt class="text-slate-500">Address</dt><dd class="col-span-2 break-words"><?= m2_e($parcel['recipient_address']) ?></dd>
        <dt class="text-slate-500">Weight</dt><dd class="col-span-2"><?= m2_e($parcel['weight_kg']) ?> kg</dd>
    </dl>

    <h2 class="font-semibold text-slate-700 mb-2">Status History</h2>
    <table class="w-full text-sm">
        <thead class="bg-slate-50 text-left text-slate-600"><tr><th class="p-2">Status</th><th class="p-2">Date and time</th></tr></thead>
        <tbody>
        <?php foreach ($history as $row): ?>
            <tr class="border-t">
                <td class="p-2"><?= m2_e($row['status']) ?></td>
                <td class="p-2"><?= m2_e($row['changed_at']) ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
<?php endif; ?>

<p class="mt-4 text-sm"><a href="seller_parcels.php" class="text-blue-600 underline">Back to My Parcels</a></p>
<?php m2_page_end();
