<?php
declare(strict_types=1);
session_start();
require_once __DIR__ . '/db.php';

$err = '';
$msg = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $fullName = trim((string)($_POST['full_name'] ?? ''));
    $email    = filter_var(trim($_POST['email'] ?? ''), FILTER_VALIDATE_EMAIL);
    $password = (string)($_POST['password'] ?? '');

    if (!$email || strlen($fullName) < 3) {
        $err = "Please enter a valid name and email address.";
    } elseif (strlen($password) < 10) {
        // Enforcing Policy P2: Passwords must be at least 10 characters
        $err = "Password must be at least 10 characters long.";
    } else {
        $stmt = $pdo->prepare('SELECT user_id FROM users WHERE email = :email LIMIT 1');
        $stmt->execute(['email' => $email]);
        if ($stmt->fetch()) {
            $err = "An account with this email already exists.";
        } else {
            $hash = password_hash($password, PASSWORD_BCRYPT, ['cost' => 12]);
            $ins  = $pdo->prepare('INSERT INTO users (full_name, email, password_hash, role, is_active) VALUES (:name, :email, :hash, "seller", 1)');
            $ins->execute([
                'name'  => htmlspecialchars($fullName, ENT_QUOTES, 'UTF-8'),
                'email' => $email,
                'hash'  => $hash
            ]);
            $msg = "Seller registration successful. Please log in.";
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Seller Registration | ParcelTrack Lite</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="style.css?v=11">
</head>
<body class="bg-slate-100 flex items-center justify-center min-h-screen">
    <div class="bg-white p-8 rounded shadow-md w-full max-w-md">
        <h2 class="text-2xl font-bold mb-4 text-center text-slate-800">Seller Self-Registration</h2>
        <?php if ($err): ?><div class="bg-red-100 text-red-700 p-3 rounded mb-4 text-sm font-medium"><?= htmlspecialchars($err, ENT_QUOTES, 'UTF-8'); ?></div><?php endif; ?>
        <?php if ($msg): ?><div class="bg-green-100 text-green-700 p-3 rounded mb-4 text-sm font-medium"><?= htmlspecialchars($msg, ENT_QUOTES, 'UTF-8'); ?></div><?php endif; ?>
        <form method="POST" action="register.php" autocomplete="off" class="space-y-4">
            <div>
                <label class="block text-sm font-medium text-slate-700">Full Name / Business Name</label>
                <input type="text" name="full_name" autocomplete="off" readonly onfocus="this.removeAttribute('readonly');" required class="w-full mt-1 p-2 border rounded">
            </div>
            <div>
                <label class="block text-sm font-medium text-slate-700">Email Address</label>
                <input type="email" name="email" autocomplete="off" readonly onfocus="this.removeAttribute('readonly');" required class="w-full mt-1 p-2 border rounded">
            </div>
            <div>
                <label class="block text-sm font-medium text-slate-700">Password (Min 10 characters)</label>
                <div class="relative mt-1">
                    <input type="password" id="reg_password" name="password" minlength="10" autocomplete="new-password" readonly onfocus="this.removeAttribute('readonly');" required class="w-full p-2 border rounded password-field">
                    <button type="button" onclick="togglePassword('reg_password', 'reg_eye_open', 'reg_eye_closed')" aria-label="Toggle password visibility" class="toggle-eye-btn absolute inset-y-0 right-3 flex items-center">
                        <svg id="reg_eye_open" xmlns="http://www.w3.org/2000/svg" class="h-5 w-5 hidden" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
                            <path stroke-linecap="round" stroke-linejoin="round" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z" />
                        </svg>
                        <svg id="reg_eye_closed" xmlns="http://www.w3.org/2000/svg" class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M13.875 18.825A10.05 10.05 0 0112 19c-4.478 0-8.268-2.943-9.543-7a9.97 9.97 0 011.563-3.029m5.858.908a3 3 0 114.243 4.243M9.878 9.878l4.242 4.242M9.88 9.88l-3.29-3.29m7.532 7.532l3.29 3.29M3 3l3.59 3.59m0 0A9.953 9.953 0 0112 5c4.478 0 8.268 2.943 9.543 7a10.025 10.025 0 01-4.132 5.411m0 0L21 21" />
                        </svg>
                    </button>
                </div>
            </div>
            <button type="submit" class="w-full bg-blue-600 text-white py-2 rounded hover:bg-blue-700 font-semibold">
                Register Seller Account
            </button>
        </form>
        <p class="mt-4 text-center text-sm">
            Already registered? <a href="login.php" class="text-blue-600 underline">Back to Login</a>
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
