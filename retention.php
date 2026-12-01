<?php
declare(strict_types=1);
require_once __DIR__ . '/auth.php';
$user = require_role('admin');
require_once __DIR__ . '/m2_helpers.php';   // M2_ANONYMISED: same marker values as anonymise_parcels.php

// Policy P3: recipient data is anonymised and proof photos deleted 12 months after delivery.
// The age is counted from the LAST status change, because a failed parcel can be tried again.
$dueWhere = "current_status IN ('Delivered','Failed')
    AND parcel_id IN (SELECT parcel_id FROM status_history
                       GROUP BY parcel_id HAVING MAX(changed_at) <= :cutoff)
    AND (recipient_name <> :m1 OR recipient_phone <> '' OR recipient_address <> :m2)";
$dueParams = [
    'cutoff' => (new DateTimeImmutable('-12 months'))->format('Y-m-d H:i:s'),
    'm1'     => M2_ANONYMISED,
    'm2'     => M2_ANONYMISED,
];

// Photos still stored for anonymised parcels, including ones anonymised on Member 2's page.
// An empty phone number marks an anonymised parcel: registration never accepts one.
$photoWhere = "photo_file IS NOT NULL
    AND parcel_id IN (SELECT parcel_id FROM parcels WHERE recipient_name = :m AND recipient_phone = '')";

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    try {
        $pdo->beginTransaction();

        $u = $pdo->prepare("UPDATE parcels SET recipient_name = :n, recipient_phone = '', recipient_address = :a WHERE $dueWhere");
        $u->execute($dueParams + ['n' => M2_ANONYMISED, 'a' => M2_ANONYMISED]);
        $n = $u->rowCount();

        $f = $pdo->prepare("SELECT photo_file FROM status_history WHERE $photoWhere");
        $f->execute(['m' => M2_ANONYMISED]);
        $files = $f->fetchAll(PDO::FETCH_COLUMN);

        $c = $pdo->prepare("UPDATE status_history SET photo_file = NULL WHERE $photoWhere");
        $c->execute(['m' => M2_ANONYMISED]);

        $pdo->commit();
        foreach ($files as $file) { delete_proof($file); }
        log_action('RETENTION_RUN', "anonymised $n parcels, removed " . count($files) . ' photos');
        flash_set('ok', "Anonymised $n parcel(s) and removed " . count($files) . ' proof photo(s).');
    } catch (Throwable $ex) {
        if ($pdo->inTransaction()) { $pdo->rollBack(); }
        error_log('retention: ' . $ex->getMessage());
        flash_set('err', 'A system error occurred. Please try again later.');
    }
    header('Location: retention.php');
    exit;
}

$q = $pdo->prepare("SELECT COUNT(*) FROM parcels WHERE $dueWhere");
$q->execute($dueParams);
$eligible = (int)$q->fetchColumn();

$q = $pdo->prepare("SELECT COUNT(*) FROM status_history WHERE $photoWhere");
$q->execute(['m' => M2_ANONYMISED]);
$leftover = (int)$q->fetchColumn();
$nothing  = $eligible === 0 && $leftover === 0;

page_start('Data Retention');
flash_show();
?>
<p class="text-slate-600 mb-4">Policy P3: parcels Delivered or Failed more than 12 months ago have their recipient name, phone and address anonymised, and their proof photos deleted.</p>
<div class="bg-white rounded shadow p-5 max-w-md">
    <p class="mb-1"><strong><?= $eligible ?></strong> parcel(s) are due for anonymisation.</p>
    <p class="mb-4"><strong><?= $leftover ?></strong> photo(s) of already anonymised parcels are still stored.</p>
    <form method="POST" action="retention.php" onsubmit="return confirm('Permanently remove this data? This cannot be undone.');">
        <?= csrf_field() ?>
        <button class="bg-red-600 text-white px-4 py-2 rounded font-semibold hover:bg-red-700" <?= $nothing ? 'disabled style="opacity:.5"' : '' ?>>Anonymise now</button>
    </form>
</div>
<?php page_end();