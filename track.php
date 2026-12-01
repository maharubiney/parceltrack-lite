<?php
declare(strict_types=1);

/*
 * Module 2: Public parcel tracking (no login).
 * Shows only status, date and time. Recipient data is never selected (P3).
 */

require_once __DIR__ . '/db.php';

const TRACK_MAX_LOOKUPS = 10;   // lookups allowed per IP address ...
const TRACK_WINDOW_SECS = 60;   // ... within this many seconds

header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header('Referrer-Policy: no-referrer');

/** Records this lookup and returns false when the IP address has exceeded the limit. */
function lookup_allowed(PDO $pdo, string $ip): bool
{
    $now    = time();
    $cutoff = $now - TRACK_WINDOW_SECS;

    $old = $pdo->prepare('DELETE FROM tracking_lookups WHERE looked_up_at <= :cutoff');
    $old->execute(['cutoff' => $cutoff]);

    // Insert first, then count, so that parallel requests cannot all slip under the limit
    $add = $pdo->prepare('INSERT INTO tracking_lookups (ip_address, looked_up_at) VALUES (:ip, :now)');
    $add->execute(['ip' => $ip, 'now' => $now]);

    $count = $pdo->prepare('SELECT COUNT(*) FROM tracking_lookups WHERE ip_address = :ip AND looked_up_at > :cutoff');
    $count->execute(['ip' => $ip, 'cutoff' => $cutoff]);

    return (int)$count->fetchColumn() <= TRACK_MAX_LOOKUPS;
}

$error   = '';
$history = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $input      = $_POST['tracking_no'] ?? '';
    $trackingNo = is_string($input) ? strtoupper(trim($input)) : '';

    try {
        if (!lookup_allowed($pdo, (string)($_SERVER['REMOTE_ADDR'] ?? ''))) {
            http_response_code(429);
            header('Retry-After: ' . TRACK_WINDOW_SECS);
            $error = 'Too many lookups. Please wait a minute and try again.';
        } elseif (!preg_match('/\A[A-Z0-9-]{6,32}\z/', $trackingNo)) {
            $error = 'No parcel found for that tracking number.';
        } else {
            $stmt = $pdo->prepare(
                'SELECT h.status, h.changed_at
                   FROM status_history h
                   JOIN parcels p ON p.parcel_id = h.parcel_id
                  WHERE p.tracking_no = :tracking_no
                  ORDER BY h.history_id'
            );
            $stmt->execute(['tracking_no' => $trackingNo]);
            $history = $stmt->fetchAll();

            if (!$history) {
                $error = 'No parcel found for that tracking number.';
            }
        }
    } catch (Throwable $ex) {
        error_log('track: ' . $ex->getMessage());   // technical detail to log only (P4)
        http_response_code(500);
        $error = 'A system error occurred. Please try again later.';
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Track Parcel | ParcelTrack Lite</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="style.css?v=11">
</head>
<body class="bg-slate-100 flex items-center justify-center min-h-screen p-4">
    <div class="bg-white p-8 rounded shadow-md w-full max-w-md">
        <h1 class="text-2xl font-bold mb-4 text-center text-slate-800">Track Your Parcel</h1>

        <?php if ($error): ?>
            <div class="bg-red-100 text-red-700 p-3 rounded mb-4 text-sm font-medium">
                <?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?>
            </div>
        <?php endif; ?>

        <form method="POST" action="track.php" class="space-y-4">
            <div>
                <label for="tracking_no" class="block text-sm font-medium text-slate-700">Tracking Number</label>
                <input type="text" id="tracking_no" name="tracking_no" required maxlength="32" autocomplete="off"
                       class="w-full mt-1 p-2 border rounded font-mono uppercase">
            </div>
            <button type="submit" class="w-full bg-blue-600 text-white py-2 rounded hover:bg-blue-700 font-semibold">
                Track Parcel
            </button>
        </form>

        <?php if ($history): ?>
            <h2 class="font-semibold text-slate-700 mt-6 mb-2">Status History</h2>
            <table class="w-full text-sm">
                <thead class="bg-slate-50 text-left text-slate-600">
                    <tr><th class="p-2">Status</th><th class="p-2">Date and time</th></tr>
                </thead>
                <tbody>
                <?php foreach ($history as $row): ?>
                    <tr class="border-t">
                        <td class="p-2 font-medium"><?= htmlspecialchars((string)$row['status'], ENT_QUOTES, 'UTF-8') ?></td>
                        <td class="p-2"><?= htmlspecialchars((string)$row['changed_at'], ENT_QUOTES, 'UTF-8') ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
        <p class="mt-4 text-center text-sm"><a href="dashboard.php" class="text-slate-600 underline">&larr; Back</a></p>
    </div>
</body>
</html>
