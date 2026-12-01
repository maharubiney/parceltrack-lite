<?php
/**
 * ParcelTrack Lite | Shared access control (used by all modules) and Member 3 helpers.
 * Include with:  require_once __DIR__ . '/auth.php';
 * Relies on Member 1's db.php ($pdo) and session keys user_id / role / full_name.
 * Parcel tables come from Member 2's m2_schema.sql.
 */
declare(strict_types=1);

ini_set('display_errors', '0');   // errors go to the server log only (P4)

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once __DIR__ . '/db.php';

const PARCEL_STATUSES  = ['Registered', 'Assigned', 'Out for Delivery', 'Delivered', 'Failed'];
const STATUS_FLOW      = ['Assigned' => ['Out for Delivery'], 'Out for Delivery' => ['Delivered', 'Failed']];
const FINAL_STATUSES   = ['Delivered', 'Failed'];
const MAX_PROOF_BYTES  = 2097152;   // 2 MB
const MAX_PROOF_PIXELS = 25000000;  // guards against decompression bombs

/** An error whose message is safe to show to the user. */
class UserError extends RuntimeException {}

/* ---------- output / CSRF ---------- */

function e(?string $v): string
{
    return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
}

function csrf_token(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf" value="' . e(csrf_token()) . '">';
}

function csrf_check(): void
{
    $sent = (string)($_POST['csrf'] ?? '');
    if ($sent === '' || !hash_equals((string)($_SESSION['csrf'] ?? ''), $sent)) {
        log_action('CSRF_REJECTED', basename($_SERVER['SCRIPT_NAME'] ?? ''), false);
        http_response_code(400);
        exit('Invalid request. Please go back, refresh the page and try again.');
    }
}

/* ---------- logging (policy P5: never log passwords or full addresses) ---------- */

function log_action(string $action, string $details = '', bool $ok = true, ?int $uid = null): void
{
    global $pdo;
    if ($uid === null && isset($_SESSION['user_id'])) {
        $uid = (int)$_SESSION['user_id'];
    }
    $ip = $_SERVER['REMOTE_ADDR'] ?? 'cli';
    $details = mb_substr($details, 0, 250);
    try {
        $s = $pdo->prepare('INSERT INTO audit_logs (user_id, action, ip_address, status_flag, details)
                            VALUES (:u, :a, :ip, :f, :d)');
        $s->execute(['u' => $uid, 'a' => $action, 'ip' => $ip, 'f' => $ok ? 1 : 0, 'd' => $details]);
    } catch (PDOException $ex) {
        try {   // audit_logs has no `details` column yet: still log the event
            $s = $pdo->prepare('INSERT INTO audit_logs (user_id, action, ip_address, status_flag)
                                VALUES (:u, :a, :ip, :f)');
            $s->execute(['u' => $uid, 'a' => $action, 'ip' => $ip, 'f' => $ok ? 1 : 0]);
        } catch (PDOException $ex2) {
            error_log('Audit log failure: ' . $ex2->getMessage());
        }
    }
}

/* ---------- access control (policy P1), always verified against the database ---------- */

function current_user(): ?array
{
    global $pdo;
    $uid = (int)($_SESSION['user_id'] ?? 0);
    if ($uid <= 0) {
        return null;
    }
    $s = $pdo->prepare('SELECT user_id, full_name, role, is_active FROM users WHERE user_id = :id LIMIT 1');
    $s->execute(['id' => $uid]);
    $u = $s->fetch();
    if (!$u || (int)$u['is_active'] !== 1) {
        return null;   // deleted or disabled account (e.g. rider who left)
    }
    return $u;
}

/** Ensures the user is logged in. Redirects to login.php if not. */
function require_login(): void
{
    if (empty($_SESSION['user_id']) || empty($_SESSION['role'])) {
        header('Location: login.php');
        exit;
    }
}

/** Stops the request unless the logged-in, still-active user has one of the roles. */
function require_role(string ...$roles): array
{
    $u = current_user();
    if ($u === null) {
        if (!empty($_SESSION['user_id'])) {   // account was disabled mid-session
            $_SESSION = [];
            session_destroy();
        }
        header('Location: login.php');
        exit;
    }
    if (!in_array($u['role'], $roles, true)) {
        log_action('ACCESS_DENIED', basename($_SERVER['SCRIPT_NAME'] ?? ''), false, (int)$u['user_id']);
        http_response_code(403);
        exit('Access denied.');
    }
    $_SESSION['role'] = $u['role'];
    $_SESSION['full_name'] = $u['full_name'];
    return $u;
}

/* ---------- flash messages ---------- */

function flash_set(string $type, string $msg): void
{
    $_SESSION['flash'] = ['type' => $type, 'msg' => $msg];
}

function flash_show(): void
{
    if (empty($_SESSION['flash'])) {
        return;
    }
    $f = $_SESSION['flash'];
    unset($_SESSION['flash']);
    $cls = $f['type'] === 'ok' ? 'bg-green-100 text-green-700' : 'bg-red-100 text-red-700';
    echo '<div class="' . $cls . ' p-3 rounded mb-4 text-sm font-medium">' . e($f['msg']) . '</div>';
}

/* ---------- layout ---------- */

function status_badge(string $status): string
{
    $map = [
        'Registered'       => 'bg-slate-200 text-slate-700',
        'Assigned'         => 'bg-blue-100 text-blue-700',
        'Out for Delivery' => 'bg-amber-100 text-amber-700',
        'Delivered'        => 'bg-green-100 text-green-700',
        'Failed'           => 'bg-red-100 text-red-700',
    ];
    $cls = $map[$status] ?? 'bg-slate-200 text-slate-700';
    return '<span class="px-2 py-0.5 rounded text-xs font-semibold ' . $cls . '">' . e($status) . '</span>';
}

function page_start(string $title): void
{
    header('Cache-Control: no-store');            // these pages can show personal data
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: DENY');

    if (($_SESSION['role'] ?? '') === 'admin') {
        admin_page_start($title);
        return;
    }

    $role = (string)($_SESSION['role'] ?? '');
    $links = ['<a href="dashboard.php" class="hover:underline">Home</a>'];
    if ($role === 'rider') {
        $links[] = '<a href="rider_parcels.php" class="hover:underline">My Parcels</a>';
    }
    $links[] = '<a href="logout.php" class="hover:underline text-red-300">Logout</a>';
    echo '<!DOCTYPE html><html lang="en"><head><meta charset="UTF-8">'
       . '<meta name="viewport" content="width=device-width, initial-scale=1">'
       . '<title>' . e($title) . ' | ParcelTrack Lite</title>'
       . '<script src="https://cdn.tailwindcss.com"></script></head>'
       . '<body class="bg-slate-100 min-h-screen">'
       . '<nav class="bg-slate-800 text-white px-4 py-3 flex flex-wrap gap-4 items-center text-sm">'
       . '<span class="font-bold">RapidExpress</span>' . implode('', $links)
       . '<span class="ml-auto text-slate-300">' . e((string)($_SESSION['full_name'] ?? '')) . ' (' . e($role) . ')</span></nav>'
       . '<main class="max-w-5xl mx-auto p-4 md:p-6">';
}

/** Admin layout: sidebar and header clearly marked ADMIN. Only reached when the role is admin. */
function admin_page_start(string $title): void
{
    $current = basename((string)($_SERVER['SCRIPT_NAME'] ?? ''));
    $menu = [
        'admin_dashboard.php' => 'Dashboard',
        'assign_parcel.php'   => 'Assign Parcels',
        'create_rider.php'    => 'Create Rider',
        'retention.php'       => 'Data Retention',
        'anonymise_parcels.php' => 'Anonymise Old Data',
        'track.php'           => 'Track a Parcel',
    ];
    $nav = '';
    foreach ($menu as $file => $label) {
        $active = $file === $current ? ' class="active" aria-current="page"' : '';
        $nav .= '<a href="' . $file . '"' . $active . '>' . $label . '</a>';
    }

    echo '<!DOCTYPE html><html lang="en"><head><meta charset="UTF-8">'
       . '<meta name="viewport" content="width=device-width, initial-scale=1">'
       . '<title>[ADMIN] ' . e($title) . ' | ParcelTrack Lite</title>'
       . '<script src="https://cdn.tailwindcss.com"></script>'
       . '<link rel="stylesheet" href="admin.css?v=1"></head>'
       . '<body class="admin">'
       . '<aside class="admin-side">'
       .   '<div class="admin-brand">RapidExpress<span>ADMIN PANEL</span></div>'
       .   '<nav>' . $nav . '</nav>'
       .   '<nav class="admin-side-foot"><a href="change_password.php">Change Password</a><a href="logout.php">Logout</a></nav>'
       . '</aside>'
       . '<div class="admin-body">'
       . '<header class="admin-top">'
       .   '<div><span class="admin-tag">ADMIN</span><h1>' . e($title) . '</h1></div>'
       .   '<div class="admin-who">Signed in as <strong>' . e((string)($_SESSION['full_name'] ?? '')) . '</strong><br>Administrator</div>'
       . '</header>'
       . '<main class="admin-main">';
}

function page_end(): void
{
    echo ($_SESSION['role'] ?? '') === 'admin' ? '</main></div></body></html>' : '</main></body></html>';
}

/* ---------- proof-of-delivery photo storage (policy P3, rubric 2a) ---------- */

/** Prefers a folder OUTSIDE the web root; falls back to a deny-all folder on shared hosting. */
function proof_dir(): string
{
    static $dir = null;
    if ($dir !== null) {
        return $dir;
    }
    $env = $GLOBALS['env'] ?? [];
    $candidates = [];
    if (!empty($env['UPLOAD_DIR'])) {
        $candidates[] = rtrim((string)$env['UPLOAD_DIR'], '/\\');
    }
    $candidates[] = dirname(__DIR__) . '/private_uploads';   // outside the web root
    $candidates[] = __DIR__ . '/uploads_protected';          // fallback inside web root
    foreach ($candidates as $c) {
        if (!@is_dir($c)) {
            @mkdir($c, 0750, true);
        }
        if (@is_dir($c) && @is_writable($c)) {
            $real = realpath($c);
            $web  = realpath(__DIR__);
            if ($real !== false && $web !== false && strpos($real . DIRECTORY_SEPARATOR, $web . DIRECTORY_SEPARATOR) === 0) {
                @file_put_contents($real . '/.htaccess', "Require all denied\n");   // block direct URL access
                @file_put_contents($real . '/index.html', '');
            }
            return $dir = $real;
        }
    }
    throw new RuntimeException('No writable upload directory available.');
}

/**
 * Validates and stores one JPG/PNG. Checks size, real MIME type, real image content and
 * pixel count; re-encodes with GD (strips EXIF/GPS and hidden payloads); random filename.
 * Returns the stored file name.
 */
function save_proof(array $f): string
{
    if (!isset($f['error']) || is_array($f['error'])) {
        throw new UserError('Please attach exactly one photo.');
    }
    if ($f['error'] === UPLOAD_ERR_NO_FILE) {
        throw new UserError('A proof-of-delivery photo is required.');
    }
    if ($f['error'] === UPLOAD_ERR_INI_SIZE || $f['error'] === UPLOAD_ERR_FORM_SIZE) {
        throw new UserError('The photo is too large (maximum 2 MB).');
    }
    if ($f['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($f['tmp_name'])) {
        throw new UserError('Upload failed. Please try again.');
    }
    if ((int)$f['size'] > MAX_PROOF_BYTES || (int)$f['size'] <= 0) {
        throw new UserError('The photo is too large (maximum 2 MB).');
    }

    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name']);   // real content, not the client's claim
    $ext  = ['image/jpeg' => 'jpg', 'image/png' => 'png'][$mime] ?? null;
    $info = $ext ? @getimagesize($f['tmp_name']) : false;
    if ($ext === null || $info === false
        || !in_array($info[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG], true)
        || ($info[0] * $info[1]) > MAX_PROOF_PIXELS) {
        throw new UserError('Only genuine JPG or PNG photos are allowed.');
    }

    $name = bin2hex(random_bytes(16)) . '.' . $ext;                  // never reuse the client's file name
    $dest = proof_dir() . DIRECTORY_SEPARATOR . $name;

    if (function_exists('imagecreatefromjpeg')) {
        $img = $ext === 'jpg' ? @imagecreatefromjpeg($f['tmp_name']) : @imagecreatefrompng($f['tmp_name']);
        if (!$img) {
            throw new UserError('The photo could not be processed. Please use a different photo.');
        }
        if ($ext === 'png') {
            imagealphablending($img, false);
            imagesavealpha($img, true);
        }
        $ok = $ext === 'jpg' ? imagejpeg($img, $dest, 85) : imagepng($img, $dest);
        if (!$ok) {
            throw new RuntimeException('Could not write re-encoded image.');
        }
    } elseif (!move_uploaded_file($f['tmp_name'], $dest)) {   // GD missing: validated original is stored
        throw new RuntimeException('Could not move uploaded file.');
    }
    @chmod($dest, 0640);
    return $name;
}

function delete_proof(?string $name): void
{
    if ($name && preg_match('/^[a-f0-9]{32}\.(jpg|png)$/', $name)) {
        @unlink(proof_dir() . DIRECTORY_SEPARATOR . $name);
    }
}