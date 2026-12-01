<?php
declare(strict_types=1);

/* Module 2: Seller views and searches their own parcels only. */

require_once __DIR__ . '/auth.php';
require_role('seller');
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/m2_helpers.php';
m2_security_headers();

$sellerId = (int)$_SESSION['user_id'];
$search   = '';
$page     = 1;

// Search is sent by POST so that names and phone numbers do not end up in URLs or access logs
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    m2_csrf_check();
    // First 100 characters, without cutting a multi-byte character in half
    $search = preg_match('/\A.{0,100}/us', m2_input($_POST, 'q'), $m) ? $m[0] : '';
    $page   = max(1, (int)m2_input($_POST, 'page'));
}

$error   = '';
$parcels = [];
$total   = 0;
$pages   = 1;

try {
    // The ownership condition is always applied, with or without a search term (P1)
    $from   = 'FROM parcels p JOIN m2_parcel_details d ON d.parcel_id = p.parcel_id WHERE d.seller_id = :sid';
    $params = ['sid' => $sellerId];

    if ($search !== '') {
        // Escape LIKE wildcards so that % and _ are searched as normal characters
        $escape = static fn(string $s): string => str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $s);
        $digits = (string)preg_replace('/[\s-]+/', '', $search);   // phone numbers are stored without spaces or dashes

        $from .= " AND (p.tracking_no LIKE :q1 ESCAPE '!'
                    OR p.recipient_name LIKE :q2 ESCAPE '!'
                    OR p.recipient_phone LIKE :q3 ESCAPE '!')";
        $params['q1'] = '%' . $escape($search) . '%';
        $params['q2'] = '%' . $escape($search) . '%';
        $params['q3'] = '%' . $escape($digits !== '' ? $digits : $search) . '%';
    }

    $count = $pdo->prepare("SELECT COUNT(*) $from");
    $count->execute($params);
    $total = (int)$count->fetchColumn();
    $pages = max(1, (int)ceil($total / M2_PAGE_SIZE));
    $page  = min($page, $pages);

    $list = $pdo->prepare(
        "SELECT p.parcel_id, p.tracking_no, p.recipient_name, p.recipient_phone, p.current_status
         $from ORDER BY p.parcel_id DESC LIMIT :lim OFFSET :off"
    );
    foreach ($params as $name => $value) {
        $list->bindValue(':' . $name, $value, is_int($value) ? PDO::PARAM_INT : PDO::PARAM_STR);
    }
    $list->bindValue(':lim', M2_PAGE_SIZE, PDO::PARAM_INT);
    $list->bindValue(':off', ($page - 1) * M2_PAGE_SIZE, PDO::PARAM_INT);
    $list->execute();
    $parcels = $list->fetchAll();
} catch (Throwable $ex) {
    error_log('seller_parcels: ' . $ex->getMessage());
    $error = M2_GENERIC_ERROR;
}

m2_page_start('My Parcels');
?>
<?php if ($error): ?>
    <div class="bg-red-100 text-red-700 p-3 rounded mb-4 text-sm font-medium"><?= m2_e($error) ?></div>
<?php endif; ?>

<p class="mb-4"><a href="register_parcel.php" class="inline-block bg-blue-600 text-white px-4 py-2 rounded hover:bg-blue-700 font-semibold">Register Parcel</a></p>

<form method="POST" action="seller_parcels.php" class="flex flex-wrap gap-2 mb-4">
    <?= m2_csrf_field() ?>
    <input type="text" name="q" maxlength="100" value="<?= m2_e($search) ?>"
           placeholder="Tracking number, recipient name or phone" class="flex-1 p-2 border rounded">
    <button type="submit" class="bg-blue-600 text-white px-4 py-2 rounded hover:bg-blue-700 font-semibold">Search</button>
    <a href="seller_parcels.php" class="border px-4 py-2 rounded text-slate-700">Clear</a>
</form>

<div class="overflow-x-auto">
    <table class="w-full text-sm">
        <thead class="bg-slate-50 text-left text-slate-600">
            <tr><th class="p-2">Tracking no.</th><th class="p-2">Recipient</th><th class="p-2">Phone</th><th class="p-2">Status</th><th class="p-2"></th></tr>
        </thead>
        <tbody>
        <?php foreach ($parcels as $p): ?>
            <tr class="border-t">
                <td class="p-2 font-mono"><?= m2_e($p['tracking_no']) ?></td>
                <td class="p-2"><?= m2_e($p['recipient_name']) ?></td>
                <td class="p-2"><?= m2_e($p['recipient_phone']) ?></td>
                <td class="p-2"><?= m2_e($p['current_status']) ?></td>
                <td class="p-2"><a href="seller_parcel.php?id=<?= (int)$p['parcel_id'] ?>" class="text-blue-600 underline">View</a></td>
            </tr>
        <?php endforeach; ?>
        <?php if (!$parcels && !$error): ?>
            <tr><td colspan="5" class="p-3 text-slate-500">No parcels found.</td></tr>
        <?php endif; ?>
        </tbody>
    </table>
</div>

<form method="POST" action="seller_parcels.php" class="flex justify-between items-center mt-4 text-sm">
    <?= m2_csrf_field() ?>
    <input type="hidden" name="q" value="<?= m2_e($search) ?>">
    <span class="text-slate-600">Page <?= $page ?> of <?= $pages ?> &middot; <?= $total ?> parcels</span>
    <span class="space-x-3">
        <?php if ($page > 1): ?><button name="page" value="<?= $page - 1 ?>" class="text-blue-600 underline">&larr; Previous</button><?php endif; ?>
        <?php if ($page < $pages): ?><button name="page" value="<?= $page + 1 ?>" class="text-blue-600 underline">Next &rarr;</button><?php endif; ?>
    </span>
</form>
<?php m2_page_end();
