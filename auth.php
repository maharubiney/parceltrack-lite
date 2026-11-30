<?php
declare(strict_types=1);

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

/**
 * Ensures the user is logged in. Redirects to login.php if not.
 */
function require_login(): void
{
    if (empty($_SESSION['user_id']) || empty($_SESSION['role'])) {
        header('Location: login.php');
        exit;
    }
}

/**
 * Ensures the logged-in user holds a specific role (Policy P1: Access Control).
 */
function require_role(string $expected_role): void
{
    require_login();
    if ($_SESSION['role'] !== $expected_role) {
        http_response_code(403);
        exit('Access Denied: Unauthorized role.');
    }
}
