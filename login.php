<?php
declare(strict_types=1);
session_start();
require_once __DIR__ . '/db.php';

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = filter_var(trim($_POST['email'] ?? ''), FILTER_VALIDATE_EMAIL);
    $password = (string)($_POST['password'] ?? '');

    if (!$email || empty($password)) {
        $error = "Invalid email or password.";
    } else {

        $stmt = $pdo->prepare('SELECT user_id, full_name, password_hash, role, failed_attempts, lockout_until, is_active FROM users WHERE email = :email LIMIT 1');
        $stmt->execute(['email' => $email]);
        $user = $stmt->fetch();

        $now = new DateTimeImmutable();

        if ($user && $user['lockout_until'] && new DateTimeImmutable($user['lockout_until']) > $now) {
            $error = "Account is temporarily locked due to multiple failed login attempts. Please try again later.";
        } else {

            if ($user && (int)$user['is_active'] === 1 && password_verify($password, $user['password_hash'])) {

                $reset = $pdo->prepare('UPDATE users SET failed_attempts = 0, lockout_until = NULL WHERE user_id = :id');
                $reset->execute(['id' => $user['user_id']]);

                session_regenerate_id(true);
                $_SESSION['user_id']   = $user['user_id'];
                $_SESSION['role']      = $user['role'];
                $_SESSION['full_name'] = $user['full_name'];

                $log = $pdo->prepare('INSERT INTO audit_logs (user_id, action, ip_address, status_flag) VALUES (:uid, "LOGIN_SUCCESS", :ip, 1)');
                $log->execute(['uid' => $user['user_id'], 'ip' => $_SERVER['REMOTE_ADDR']]);

                header("Location: dashboard.php");
                exit;
            } else {
                if ($user) {
                    $attempts = (int)$user['failed_attempts'] + 1;
                    $lockoutTime = ($attempts >= 5) ? (new DateTimeImmutable('+15 minutes'))->format('Y-m-d H:i:s') : null;
                    $upd = $pdo->prepare('UPDATE users SET failed_attempts = :att, lockout_until = :lock WHERE user_id = :id');
                    $upd->execute(['att' => $attempts, 'lock' => $lockoutTime, 'id' => $user['user_id']]);
                }

                $log = $pdo->prepare('INSERT INTO audit_logs (user_id, action, ip_address, status_flag) VALUES (:uid, "LOGIN_FAILED", :ip, 0)');
                $log->execute(['uid' => $user['user_id'] ?? null, 'ip' => $_SERVER['REMOTE_ADDR']]);

                $error = "Invalid email or password.";
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
    
<head>
    <meta charset="UTF-8">
    <title>ParcelTrack Lite | RapidExpress</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="style.css?v=11">
</head>
    
<body class="bg-slate-100 flex items-center justify-center min-h-screen">
    <div class="bg-white p-8 rounded shadow-md w-full max-w-md">
        <h2 class="text-2xl font-bold mb-4 text-center text-slate-800">RapidExpress Login</h2>
        <?php if ($error): ?>
            <div class="bg-red-100 text-red-700 p-3 rounded mb-4 text-sm font-medium">
                <?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8'); ?>
            </div>
        <?php endif; ?>
        <form id="loginForm" method="POST" action="login.php" class="space-y-4">
            <div>
                <label class="block text-sm font-medium text-slate-700">Email Address</label>
                <input type="email" id="login_email" name="email" autocomplete="email" readonly
                       onpointerdown="this.removeAttribute('readonly');"
                       onfocus="this.removeAttribute('readonly');"
                       required class="w-full mt-1 p-2 border rounded">
            </div>
            <div>
                <label class="block text-sm font-medium text-slate-700">Password</label>
                <div class="relative mt-1">
                    <input type="password" id="login_password" name="password" autocomplete="current-password" readonly
                           onpointerdown="this.removeAttribute('readonly');"
                           onfocus="this.removeAttribute('readonly');"
                           required class="w-full p-2 border rounded password-field">
                    <button type="button" onclick="togglePassword('login_password', 'eye_open', 'eye_closed')" aria-label="Toggle password visibility" class="toggle-eye-btn absolute inset-y-0 right-3 flex items-center">
                        <svg id="eye_open" xmlns="http://www.w3.org/2000/svg" class="h-5 w-5 hidden" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
                            <path stroke-linecap="round" stroke-linejoin="round" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z" />
                        </svg>
                        <svg id="eye_closed" xmlns="http://www.w3.org/2000/svg" class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M13.875 18.825A10.05 10.05 0 0112 19c-4.478 0-8.268-2.943-9.543-7a9.97 9.97 0 011.563-3.029m5.858.908a3 3 0 114.243 4.243M9.878 9.878l4.242 4.242M9.88 9.88l-3.29-3.29m7.532 7.532l3.29 3.29M3 3l3.59 3.59m0 0A9.953 9.953 0 0112 5c4.478 0 8.268 2.943 9.543 7a10.025 10.025 0 01-4.132 5.411m0 0L21 21" />
                        </svg>
                    </button>
                </div>
            </div>
            <button type="submit" class="w-full bg-blue-600 text-white py-2 rounded hover:bg-blue-700 font-semibold">
                Sign In
            </button>
        </form>
        <p class="mt-4 text-center text-sm">
            Seller? <a href="register.php" class="text-blue-600 underline">Register here</a>
        </p>
    </div>

    <script>
    function togglePassword(inputId, openId, closedId) {
        const input = document.getElementById(inputId);
        const eyeOpen = document.getElementById(openId);
        const eyeClosed = document.getElementById(closedId);

        if (input.type === 'password') {
            input.type = 'text';
            eyeClosed.classList.add('hidden');
            eyeOpen.classList.remove('hidden');
        } else {
            input.type = 'password';
            eyeOpen.classList.add('hidden');
            eyeClosed.classList.remove('hidden');
        }
    }
    </script>
</body>
</html>
