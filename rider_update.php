<?php
declare(strict_types=1);
require_once __DIR__ . '/auth.php';
$user = require_role('rider');
$uid  = (int)$user['user_id'];

/** Loads a parcel ONLY if it is assigned to this rider (server-side ownership check). */
function load_parcel(PDO $pdo, int $pid, int $rid, bool $lock = false): ?array
{
    $sql = 'SELECT p.parcel_id, p.tracking_no, p.recipient_name, p.recipient_phone, p.recipient_address, p.current_status,
                   d.weight_kg
              FROM parcels p LEFT JOIN m2_parcel_details d ON d.parcel_id = p.parcel_id
             WHERE p.parcel_id = :p AND p.assigned_rider_id = :r LIMIT 1' . ($lock ? ' FOR UPDATE' : '');
    $s = $pdo->prepare($sql);
    $s->execute(['p' => $pid, 'r' => $rid]);
    return $s->fetch() ?: null;
}

/** Statuses the rider may choose next. An anonymised parcel (no phone) can no longer be delivered. */
function allowed_next(array $p): array
{
    return $p['recipient_phone'] === '' ? [] : (STATUS_FLOW[$p['current_status']] ?? []);
}

$pid    = (int)($_POST['parcel_id'] ?? $_GET['id'] ?? 0);
$parcel = $pid > 0 ? load_parcel($pdo, $pid, $uid) : null;

if (!$parcel) {
    // Same answer whether the parcel does not exist or belongs to someone else (no ID enumeration)
    if ($pid > 0) {
        log_action('ACCESS_DENIED', "rider tried parcel $pid", false);
    }
    http_response_code(404);
    page_start('Not found');
    echo '<div class="bg-white p-6 rounded shadow"><p>Parcel not found.</p><a class="text-blue-600 underline" href="rider_parcels.php">Back to my parcels</a></div>';
    page_end();
    exit;
}

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (empty($_POST) && (int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
        $error = 'The photo is too large (maximum 2 MB).';   // request exceeded post_max_size
    } else {
        csrf_check();
        $new   = (string)($_POST['new_status'] ?? '');
        $saved = null;
        try {
            $pdo->beginTransaction();
            $p = load_parcel($pdo, $pid, $uid, true);   // re-check ownership while holding the row lock
            if (!$p) {
                throw new UserError('Parcel not found.');
            }
            $allowed = allowed_next($p);
            if (!in_array($new, $allowed, true)) {
                throw new UserError('That status change is not allowed for this parcel.');
            }
            // Photo is mandatory for Delivered and optional for Failed. Any photo sent is fully checked.
            $hasFile = ($_FILES['photo']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE;
            if ($new === 'Delivered' || ($new === 'Failed' && $hasFile)) {
                $saved = save_proof($_FILES['photo'] ?? ['error' => UPLOAD_ERR_NO_FILE]);
            }
            $u = $pdo->prepare('UPDATE parcels SET current_status = :s
                                 WHERE parcel_id = :p AND assigned_rider_id = :r AND current_status = :old');
            $u->execute(['s' => $new, 'p' => $pid, 'r' => $uid, 'old' => $p['current_status']]);
            if ($u->rowCount() !== 1) {
                throw new UserError('This parcel was changed by someone else. Please refresh.');
            }
            $h = $pdo->prepare('INSERT INTO status_history (parcel_id, status, changed_by, photo_file)
                                VALUES (:p, :s, :u, :f)');
            $h->execute(['p' => $pid, 's' => $new, 'u' => $uid, 'f' => $saved]);
            $pdo->commit();

            log_action('STATUS_CHANGE', "parcel $pid: {$p['current_status']} -> $new" . ($saved ? ' (photo)' : ''));
            flash_set('ok', "Parcel {$p['tracking_no']} updated to $new.");
            header('Location: rider_parcels.php');
            exit;
        } catch (UserError $ex) {
            if ($pdo->inTransaction()) { $pdo->rollBack(); }
            delete_proof($saved);
            $error = $ex->getMessage();
        } catch (Throwable $ex) {
            if ($pdo->inTransaction()) { $pdo->rollBack(); }
            delete_proof($saved);
            error_log('rider_update: ' . $ex->getMessage());   // technical detail to log only (P4)
            $error = 'A system error occurred. Please try again later.';
        }
        $parcel = load_parcel($pdo, $pid, $uid) ?? $parcel;
    }
}

$allowedNext = allowed_next($parcel);
$hist = $pdo->prepare('SELECT history_id, status, changed_at, photo_file FROM status_history WHERE parcel_id = :p ORDER BY history_id');
$hist->execute(['p' => $pid]);
$history = $hist->fetchAll();

page_start('Update Parcel');
?>
<a href="rider_parcels.php" class="text-sm text-slate-600 underline">&larr; My parcels</a>
<div class="bg-white rounded shadow p-5 mt-3 max-w-xl">
    <div class="flex justify-between items-start">
        <h1 class="text-xl font-bold font-mono"><?= e($parcel['tracking_no']) ?></h1>
        <?= status_badge($parcel['current_status']) ?>
    </div>
    <p class="mt-3 text-sm"><strong><?= e($parcel['recipient_name']) ?></strong> &middot; <?= e($parcel['recipient_phone']) ?></p>
    <p class="text-sm text-slate-600"><?= e($parcel['recipient_address']) ?></p>
    <p class="text-xs text-slate-500 mt-1 mb-4"><?= $parcel['weight_kg'] !== null ? 'Weight: ' . e((string)$parcel['weight_kg']) . ' kg' : '' ?></p>

    <?php if ($error): ?><div class="bg-red-100 text-red-700 p-3 rounded mb-4 text-sm font-medium"><?= e($error) ?></div><?php endif; ?>

    <?php if ($allowedNext && $parcel['current_status'] === 'Failed'): ?>
        <p class="text-sm text-slate-600 mb-3">The last delivery attempt failed. Choose Out for Delivery to try again.</p>
    <?php endif; ?>

    <?php if ($allowedNext): ?>
    <form method="POST" action="rider_update.php?id=<?= (int)$parcel['parcel_id'] ?>" enctype="multipart/form-data" class="space-y-4">
        <?= csrf_field() ?>
        <input type="hidden" name="parcel_id" value="<?= (int)$parcel['parcel_id'] ?>">
        <input type="hidden" name="MAX_FILE_SIZE" value="<?= MAX_PROOF_BYTES ?>">
        <fieldset>
            <legend class="text-sm font-medium text-slate-700 mb-1">New status</legend>
            <?php foreach ($allowedNext as $i => $st): ?>
                <label class="block"><input type="radio" name="new_status" value="<?= e($st) ?>" required <?= $i === 0 ? 'checked' : '' ?>> <?= e($st) ?></label>
            <?php endforeach; ?>
        </fieldset>
        <?php if (in_array('Delivered', $allowedNext, true)): ?>
        <div>
            <label class="block text-sm font-medium text-slate-700">Proof photo (JPG or PNG, max 2 MB). Required for Delivered, optional for Failed</label>
            <input type="file" name="photo" accept="image/jpeg,image/png" class="mt-1 block w-full text-sm">
        </div>
        <?php endif; ?>
        <button class="w-full bg-blue-600 text-white py-2 rounded font-semibold hover:bg-blue-700">Update status</button>
    </form>
    <?php else: ?>
        <p class="text-sm text-slate-600">This parcel is complete. No further updates are possible.</p>
    <?php endif; ?>

    <h2 class="font-semibold text-slate-700 mt-6 mb-2 text-sm">History</h2>
    <ul class="text-sm space-y-1">
    <?php foreach ($history as $h): ?>
        <li><?= status_badge($h['status']) ?> <span class="text-slate-500"><?= e($h['changed_at']) ?></span>
            <?php if ($h['photo_file']): ?> &middot; <a class="text-blue-600 underline view-photo" target="_blank" href="view_proof.php?h=<?= (int)$h['history_id'] ?>">View photo</a><?php endif; ?></li>
    <?php endforeach; ?>
    </ul>
</div>

<!-- Proof photo pop-up. The image still comes from view_proof.php, so the permission check applies. -->
<dialog id="photo-popup" class="photo-popup" aria-label="Proof of delivery photo">
    <form method="dialog"><button class="photo-close">Close</button></form>
    <img alt="Proof of delivery photo">
</dialog>
<style>
    .photo-popup { margin: auto; padding: 12px; border: 0; border-radius: 14px; max-width: min(92vw, 640px); }
    .photo-popup::backdrop { background: rgba(6, 13, 31, .75); }
    .photo-popup img { display: block; max-width: 100%; max-height: 75vh; margin: 0 auto; }
    .photo-close { display: block; margin: 0 0 10px auto; padding: 6px 14px; border-radius: 8px;
                   background: #0369a1; color: #fff; font-size: 14px; font-weight: 600; }
</style>
<script>
(function () {
    var box = document.getElementById('photo-popup');
    if (!box.showModal) { return; }   // very old browser: the link opens the photo in a new tab
    document.querySelectorAll('a.view-photo').forEach(function (link) {
        link.addEventListener('click', function (event) {
            event.preventDefault();
            box.querySelector('img').src = link.href;
            box.showModal();
        });
    });
    box.addEventListener('click', function (event) {   // clicking the dark background closes it
        if (event.target === box) { box.close(); }
    });
})();
</script>
<?php page_end();