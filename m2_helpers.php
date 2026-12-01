<?php
declare(strict_types=1);

/*
 * Module 2 helpers. Every name starts with m2_ / M2_ to avoid clashing with other modules.
 * Authentication stays in auth.php and the database connection stays in db.php.
 */

ini_set('display_errors', '0');   // errors go to the server log only (P4)

const M2_MAX_WEIGHT_KG     = 30;                // heaviest parcel accepted
const M2_PAGE_SIZE         = 25;
const M2_ANONYMISED        = '[anonymised]';
const M2_TRACKING_ALPHABET = '0123456789ABCDEFGHJKMNPQRSTVWXYZ';   // no I, L, O, U
const M2_GENERIC_ERROR     = 'A system error occurred. Please try again later.';

/** HTML output encoding (XSS protection). */
function m2_e($value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/** Headers for pages that show personal data. */
function m2_security_headers(): void
{
    header('Cache-Control: no-store');
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: DENY');
    header('Referrer-Policy: no-referrer');
}

/* ---------- CSRF protection ---------- */

function m2_csrf_token(): string
{
    if (empty($_SESSION['m2_csrf'])) {
        $_SESSION['m2_csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['m2_csrf'];
}

function m2_csrf_field(): string
{
    return '<input type="hidden" name="m2_csrf" value="' . m2_e(m2_csrf_token()) . '">';
}

function m2_csrf_check(): void
{
    $sent = $_POST['m2_csrf'] ?? '';
    if (!is_string($sent) || empty($_SESSION['m2_csrf']) || !hash_equals($_SESSION['m2_csrf'], $sent)) {
        http_response_code(403);
        exit('Invalid or expired request. Please go back, refresh the page and try again.');
    }
}

/* ---------- Input handling and validation ---------- */

/** Returns a trimmed string, or '' if the field is missing or is not a string (e.g. an array). */
function m2_input(array $source, string $key): string
{
    $value = $source[$key] ?? '';
    return is_string($value) ? trim($value) : '';
}

/**
 * Server-side validation of a new parcel.
 * Returns [clean values, error messages]. Values are stored as typed and encoded on output.
 */
function m2_validate_parcel(array $post): array
{
    $name    = m2_input($post, 'recipient_name');
    $phone   = preg_replace('/[\s-]+/', '', m2_input($post, 'recipient_phone'));
    $address = (string)preg_replace('/\s+/u', ' ', m2_input($post, 'recipient_address'));
    $weight  = m2_input($post, 'weight_kg');
    $errors  = [];

    if (!preg_match('/\A[^\p{Cc}]{2,100}\z/u', $name)) {
        $errors[] = 'Recipient name must be 2 to 100 characters.';
    }
    // Malaysian number: starts with 0, 60 or +60, followed by 8 to 10 digits
    if (!preg_match('/\A(\+?60|0)[0-9]{8,10}\z/', $phone)) {
        $errors[] = 'Enter a valid Malaysian phone number, for example 012-3456789.';
    }
    if (!preg_match('/\A[^\p{Cc}]{10,255}\z/u', $address)) {
        $errors[] = 'Address must be 10 to 255 characters.';
    }
    if (!preg_match('/\A[0-9]{1,3}(\.[0-9]{1,2})?\z/', $weight)
        || (float)$weight <= 0 || (float)$weight > M2_MAX_WEIGHT_KG) {
        $errors[] = 'Weight must be more than 0 and at most ' . M2_MAX_WEIGHT_KG . ' kg (up to 2 decimals).';
    }

    return [['name' => $name, 'phone' => $phone, 'address' => $address, 'weight' => $weight], $errors];
}

/* ---------- Tracking number ---------- */

/** "PT" + 12 characters from a cryptographically secure generator (60 bits of randomness). */
function m2_random_tracking_no(): string
{
    $code = 'PT';
    for ($i = 0; $i < 12; $i++) {
        $code .= M2_TRACKING_ALPHABET[random_int(0, strlen(M2_TRACKING_ALPHABET) - 1)];
    }
    return $code;
}

function m2_unique_tracking_no(PDO $pdo): string
{
    $check = $pdo->prepare('SELECT parcel_id FROM parcels WHERE tracking_no = :t LIMIT 1');
    for ($attempt = 0; $attempt < 5; $attempt++) {
        $candidate = m2_random_tracking_no();
        $check->execute(['t' => $candidate]);
        if (!$check->fetch()) {
            return $candidate;
        }
    }
    throw new RuntimeException('Could not generate a unique tracking number.');
}

/* ---------- Logging (existing audit_logs table, no personal data) ---------- */

function m2_audit(PDO $pdo, string $action, bool $ok): void
{
    try {
        $log = $pdo->prepare('INSERT INTO audit_logs (user_id, action, ip_address, status_flag) VALUES (:uid, :action, :ip, :flag)');
        $log->execute([
            'uid'    => $_SESSION['user_id'] ?? null,
            'action' => $action,
            'ip'     => $_SERVER['REMOTE_ADDR'] ?? '',
            'flag'   => $ok ? 1 : 0,
        ]);
    } catch (Throwable $ex) {
        error_log('m2_audit: ' . $ex->getMessage());   // a logging failure must not break the page
    }
}

/* ---------- Page layout (same Tailwind style as the existing pages) ---------- */

function m2_page_start(string $title): void
{
    ?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= m2_e($title) ?> | ParcelTrack Lite</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="style.css?v=13">
</head>
<body class="bg-slate-100 min-h-screen p-4 md:p-8">
    <div class="max-w-4xl mx-auto bg-white p-6 rounded shadow">
        <p class="text-sm mb-3"><a href="dashboard.php" class="text-slate-600 underline">&larr; Return to Dashboard</a></p>
        <h1 class="text-2xl font-bold mb-4 text-slate-800"><?= m2_e($title) ?></h1>
    <?php
}

function m2_page_end(): void
{
    echo "\n    </div>\n</body>\n</html>\n";
}
