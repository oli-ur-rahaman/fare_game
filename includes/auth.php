<?php
declare(strict_types=1);

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/db.php';

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

function current_role(): int
{
    return (int)($_SESSION['role'] ?? 0);
}

function is_superadmin(): bool
{
    return current_role() === 1;
}

function require_superadmin(): void
{
    if (!is_superadmin()) {
        header('Location: ' . BASE_PATH . '/login.php');
        exit;
    }
}

function login_user(string $mobile, string $otp): bool
{
    if ($mobile === SUPERADMIN_MOBILE && $otp === SUPERADMIN_OTP) {
        $_SESSION['role'] = 1;
        $stmt = db()->prepare('SELECT id FROM users WHERE mobile = ? LIMIT 1');
        $stmt->execute([$mobile]);
        $id = $stmt->fetchColumn();
        if (!$id) {
            $stmt = db()->prepare('INSERT INTO users (mobile, otp, role, bkash, status) VALUES (?, ?, 1, ?, 1)');
            $stmt->execute([$mobile, $otp, $mobile]);
            $id = db()->lastInsertId();
        }
        $_SESSION['user_id'] = (int)$id;
        return true;
    }
    $stmt = db()->prepare('SELECT id, role FROM users WHERE mobile = ? AND otp = ? AND status = 1 LIMIT 1');
    $stmt->execute([$mobile, $otp]);
    $user = $stmt->fetch();
    if ($user) {
        $_SESSION['role'] = (int)$user['role'];
        $_SESSION['user_id'] = (int)$user['id'];
        return true;
    }
    return false;
}

function logout_superadmin(): void
{
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $params['path'], $params['domain'], $params['secure'], $params['httponly']);
    }
    session_destroy();
}
