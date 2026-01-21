<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/db.php';

require_superadmin();
$pdo = db();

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
    $mode = $_POST['login_mode'] ?? 'formal';
    if (!in_array($mode, ['formal', 'aggressive'], true)) {
        $mode = 'formal';
    }
    $stmt = $pdo->prepare('
        INSERT INTO app_settings (setting_key, setting_value)
        VALUES (?, ?)
        ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)
    ');
    $stmt->execute(['login_mode', $mode]);
    flash('Login mode updated.');
    header('Location: ' . BASE_PATH . '/superadmin/settings.php');
    exit;
}

$stmt = $pdo->prepare('SELECT setting_value FROM app_settings WHERE setting_key = ? LIMIT 1');
$stmt->execute(['login_mode']);
$currentMode = $stmt->fetchColumn() ?: 'formal';
$flash = take_flash();
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Settings</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Manrope:wght@400;600;700&display=swap" rel="stylesheet">
    <style>
        body {
            font-family: "Manrope", sans-serif;
            background: linear-gradient(120deg, #f8fafc, #eef2ff);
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
            <span class="navbar-brand fw-bold">Settings</span>
            <div class="ms-auto">
                <a class="btn btn-outline-secondary btn-sm" href="<?= htmlspecialchars(BASE_PATH, ENT_QUOTES, 'UTF-8') ?>/superadmin/index.php">Back</a>
            </div>
        </div>
    </nav>

    <div class="container py-4">
        <?php if ($flash): ?>
            <div class="alert alert-<?= htmlspecialchars($flash['type'], ENT_QUOTES, 'UTF-8') ?>">
                <?= htmlspecialchars($flash['message'], ENT_QUOTES, 'UTF-8') ?>
            </div>
        <?php endif; ?>

        <div class="card p-4">
            <h2 class="h6 text-uppercase text-muted mb-3">Login Setting</h2>
            <form method="post" id="loginModeForm">
                <div class="btn-group" role="group" aria-label="Login mode">
                    <input type="radio" class="btn-check" name="login_mode" id="modeFormal" value="formal" <?= $currentMode === 'formal' ? 'checked' : '' ?>>
                    <label class="btn btn-outline-primary" for="modeFormal">Formal Login</label>

                    <input type="radio" class="btn-check" name="login_mode" id="modeAggressive" value="aggressive" <?= $currentMode === 'aggressive' ? 'checked' : '' ?>>
                    <label class="btn btn-outline-primary" for="modeAggressive">Aggressive Login</label>
                </div>
            </form>
        </div>
    </div>
    <script>
        const form = document.getElementById('loginModeForm');
        form.querySelectorAll('input[name="login_mode"]').forEach((input) => {
            input.addEventListener('change', () => form.submit());
        });
    </script>
</body>
</html>
