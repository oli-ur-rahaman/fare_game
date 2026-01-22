<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/db.php';

if (empty($_SESSION['user_id'])) {
    header('Location: ' . BASE_PATH . '/login.php');
    exit;
}

$pdo = db();
$userId = (int)$_SESSION['user_id'];
$stmt = $pdo->prepare('SELECT mobile, password_hash, role FROM users WHERE id = ? LIMIT 1');
$stmt->execute([$userId]);
$user = $stmt->fetch();

if (!$user) {
    header('Location: ' . BASE_PATH . '/login.php');
    exit;
}

function flash(string $message, string $type = 'success'): void
{
    $_SESSION['flash'] = ['message' => $message, 'type' => $type];
}

function take_flash(): ?array
{
    if (empty($_SESSION['flash'])) {
        return null;
    }
    $flash = $_SESSION['flash'];
    unset($_SESSION['flash']);
    return $flash;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        $current = trim($_POST['current_password'] ?? '');
        $new = trim($_POST['new_password'] ?? '');
        $confirm = trim($_POST['confirm_password'] ?? '');

        if ($new === '' || $confirm === '') {
            throw new RuntimeException('Please enter the new password and confirm it.');
        }
        if ($new !== $confirm) {
            throw new RuntimeException('New password and confirm password do not match.');
        }

        $hash = (string)($user['password_hash'] ?? '');
        if ($hash !== '' && !password_verify($current, $hash)) {
            throw new RuntimeException('Current password is incorrect.');
        }

        $newHash = password_hash($new, PASSWORD_DEFAULT);
        $stmt = $pdo->prepare('UPDATE users SET password_hash = ? WHERE id = ?');
        $stmt->execute([$newHash, $userId]);
        flash('Password updated successfully.');
        header('Location: ' . BASE_PATH . '/profile.php');
        exit;
    } catch (Throwable $e) {
        flash('Action failed: ' . $e->getMessage(), 'danger');
        header('Location: ' . BASE_PATH . '/profile.php');
        exit;
    }
}

$flash = take_flash();
$role = (int)$user['role'];
$backLink = BASE_PATH . '/index.php';
if ($role === 1) {
    $backLink = BASE_PATH . '/superadmin/index.php';
} elseif ($role === 2) {
    $backLink = BASE_PATH . '/admin/index.php';
}
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Profile</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Manrope:wght@400;600;700&display=swap" rel="stylesheet">
    <style>
        body {
            font-family: "Manrope", sans-serif;
            background: linear-gradient(120deg, #f8fafc, #f0f9ff);
            min-height: 100vh;
        }
        .card {
            border: 0;
            box-shadow: 0 16px 30px rgba(15, 23, 42, 0.1);
        }
    </style>
</head>
<body>
    <nav class="navbar navbar-expand-lg bg-white border-bottom">
        <div class="container-fluid">
            <span class="navbar-brand fw-bold">Profile</span>
            <div class="ms-auto d-flex gap-2">
                <a class="btn btn-outline-secondary btn-sm" href="<?= htmlspecialchars($backLink, ENT_QUOTES, 'UTF-8') ?>">Back</a>
                <a class="btn btn-outline-danger btn-sm" href="<?= htmlspecialchars(BASE_PATH, ENT_QUOTES, 'UTF-8') ?>/logout.php">Logout</a>
            </div>
        </div>
    </nav>

    <div class="container py-4">
        <?php if ($flash): ?>
            <div class="alert alert-<?= htmlspecialchars($flash['type'], ENT_QUOTES, 'UTF-8') ?>">
                <?= htmlspecialchars($flash['message'], ENT_QUOTES, 'UTF-8') ?>
            </div>
        <?php endif; ?>

        <div class="row g-4">
            <div class="col-lg-5">
                <div class="card p-4">
                    <h2 class="h6 text-uppercase text-muted mb-3">Account</h2>
                    <div class="mb-2"><span class="text-muted">Mobile:</span> <?= htmlspecialchars($user['mobile'], ENT_QUOTES, 'UTF-8') ?></div>
                    <div><span class="text-muted">Role:</span> <?= $role === 1 ? 'Superadmin' : ($role === 2 ? 'Admin' : 'User') ?></div>
                </div>
            </div>
            <div class="col-lg-7">
                <div class="card p-4">
                    <h2 class="h6 text-uppercase text-muted mb-3">Change Password</h2>
                    <form method="post">
                        <div class="mb-3">
                            <label class="form-label">Current Password</label>
                            <input type="password" name="current_password" class="form-control" <?= $user['password_hash'] ? 'required' : '' ?>>
                            <?php if (empty($user['password_hash'])): ?>
                                <div class="form-text">No password is set yet. You can create one now.</div>
                            <?php endif; ?>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">New Password</label>
                            <input type="password" name="new_password" class="form-control" required>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Confirm Password</label>
                            <input type="password" name="confirm_password" class="form-control" required>
                        </div>
                        <button class="btn btn-primary w-100" type="submit">Update Password</button>
                    </form>
                </div>
            </div>
        </div>
    </div>
</body>
</html>
