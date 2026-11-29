<?php
declare(strict_types=1);
require_once __DIR__ . '/auth.php';
$user = require_role('admin', 'rider');   // proof photos are never public (P3)

$hid = (int)($_GET['h'] ?? 0);
$s = $pdo->prepare(
    'SELECT h.photo_file, p.assigned_rider_id
       FROM status_history h JOIN parcels p ON p.parcel_id = h.parcel_id
      WHERE h.history_id = :h AND h.photo_file IS NOT NULL LIMIT 1'
);
$s->execute(['h' => $hid]);
$row = $s->fetch();

function not_found(): void
{
    http_response_code(404);
    exit('Not found.');
}

if (!$row) {
    not_found();
}
if ($user['role'] === 'rider' && (int)$row['assigned_rider_id'] !== (int)$user['user_id']) {
    log_action('ACCESS_DENIED', "rider tried proof $hid", false);
    not_found();
}
if (!preg_match('/^[a-f0-9]{32}\.(jpg|png)$/', (string)$row['photo_file'], $m)) {
    not_found();
}
$path = proof_dir() . DIRECTORY_SEPARATOR . $row['photo_file'];
if (!is_file($path)) {
    not_found();
}

session_write_close();
header('Content-Type: ' . ($m[1] === 'png' ? 'image/png' : 'image/jpeg'));
header('Content-Length: ' . filesize($path));
header('X-Content-Type-Options: nosniff');
header('Cache-Control: private, no-store');
header("Content-Security-Policy: default-src 'none'");
readfile($path);
