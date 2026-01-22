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

$editInterfaceId = (int)($_GET['edit_interface_id'] ?? 0);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    try {
        if ($action === 'save_login_mode') {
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
        } elseif ($action === 'create_interface') {
            $siteName = trim($_POST['site_name'] ?? '');
            $otpUrl = trim($_POST['otp_url'] ?? '');
            $helpline = trim($_POST['helpline'] ?? '');
            $stmt = $pdo->prepare('INSERT INTO interface (site_name, otp_url, helpline) VALUES (?, ?, ?)');
            $stmt->execute([$siteName, $otpUrl, $helpline]);
            flash('Interface settings created.');
        } elseif ($action === 'update_interface') {
            $id = (int)($_POST['id'] ?? 0);
            $siteName = trim($_POST['site_name'] ?? '');
            $otpUrl = trim($_POST['otp_url'] ?? '');
            $helpline = trim($_POST['helpline'] ?? '');
            $stmt = $pdo->prepare('UPDATE interface SET site_name = ?, otp_url = ?, helpline = ? WHERE id = ?');
            $stmt->execute([$siteName, $otpUrl, $helpline, $id]);
            flash('Interface settings updated.');
        } elseif ($action === 'delete_interface') {
            $id = (int)($_POST['id'] ?? 0);
            $stmt = $pdo->prepare('DELETE FROM interface WHERE id = ?');
            $stmt->execute([$id]);
            flash('Interface settings deleted.');
        } elseif ($action === 'reset_guesses') {
            $pdo->beginTransaction();
            $pdo->exec('DELETE FROM guess_item');
            $pdo->exec('DELETE FROM guess_val');
            $pdo->exec('DELETE FROM guesses');
            $pdo->commit();
            flash('Guesses reset.');
        } elseif ($action === 'reset_questions') {
            $pdo->beginTransaction();
            $pdo->exec('DELETE FROM guess_item');
            $pdo->exec('DELETE FROM guess_val');
            $pdo->exec('DELETE FROM guesses');
            $pdo->exec('DELETE FROM options');
            $pdo->exec('DELETE FROM questions');
            $pdo->exec('DELETE FROM board');
            $pdo->commit();
            flash('Questions and guesses reset.');
        } elseif ($action === 'reset_balance') {
            $pdo->exec('DELETE FROM recharge');
            flash('Balance reset.');
        } elseif ($action === 'reset_answer') {
            $pdo->exec('UPDATE options SET is_it_correct_ans = 0');
            flash('All correct answers cleared.');
        } elseif ($action === 'reset_options') {
            $pdo->exec('DELETE FROM options');
            flash('Options reset.');
        } elseif ($action === 'reset_users') {
            $pdo->exec('DELETE FROM users WHERE role NOT IN (1, 2)');
            flash('Users reset (kept admin and superadmin).');
        } elseif ($action === 'super_clean') {
            $pdo->beginTransaction();
            $pdo->exec('DELETE FROM guess_item');
            $pdo->exec('DELETE FROM guess_val');
            $pdo->exec('DELETE FROM guesses');
            $pdo->exec('DELETE FROM options');
            $pdo->exec('DELETE FROM questions');
            $pdo->exec('DELETE FROM board');
            $pdo->exec('DELETE FROM recharge');
            $pdo->exec('DELETE FROM users WHERE role NOT IN (1, 2)');
            $pdo->commit();
            flash('Super clean completed.');
        }
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        flash('Action failed: ' . $e->getMessage(), 'danger');
    }
    header('Location: ' . BASE_PATH . '/superadmin/settings.php');
    exit;
}

$stmt = $pdo->prepare('SELECT setting_value FROM app_settings WHERE setting_key = ? LIMIT 1');
$stmt->execute(['login_mode']);
$currentMode = $stmt->fetchColumn() ?: 'formal';
$flash = take_flash();
$interfaceEntries = $pdo->query('SELECT * FROM interface ORDER BY id DESC')->fetchAll();
$editInterfaceRow = null;
if ($editInterfaceId) {
    $stmt = $pdo->prepare('SELECT * FROM interface WHERE id = ?');
    $stmt->execute([$editInterfaceId]);
    $editInterfaceRow = $stmt->fetch();
}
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
            <div class="ms-auto d-flex gap-2">
                <a class="btn btn-outline-secondary btn-sm" href="<?= htmlspecialchars(BASE_PATH, ENT_QUOTES, 'UTF-8') ?>/profile.php">Profile</a>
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
                <input type="hidden" name="action" value="save_login_mode">
                <div class="btn-group" role="group" aria-label="Login mode">
                    <input type="radio" class="btn-check" name="login_mode" id="modeFormal" value="formal" <?= $currentMode === 'formal' ? 'checked' : '' ?>>
                    <label class="btn btn-outline-primary" for="modeFormal">Formal Login</label>

                    <input type="radio" class="btn-check" name="login_mode" id="modeAggressive" value="aggressive" <?= $currentMode === 'aggressive' ? 'checked' : '' ?>>
                    <label class="btn btn-outline-primary" for="modeAggressive">Aggressive Login</label>
                </div>
            </form>
        </div>

        <div class="card p-4 mt-4">
            <h2 class="h6 text-uppercase text-muted mb-3">Interface</h2>
            <div class="row g-4">
                <div class="col-lg-5">
                    <form method="post">
                        <?php if ($editInterfaceRow): ?>
                            <input type="hidden" name="action" value="update_interface">
                            <input type="hidden" name="id" value="<?= (int)$editInterfaceRow['id'] ?>">
                        <?php else: ?>
                            <input type="hidden" name="action" value="create_interface">
                        <?php endif; ?>
                        <div class="mb-3">
                            <label class="form-label">Site name</label>
                            <input type="text" name="site_name" class="form-control" required value="<?= htmlspecialchars($editInterfaceRow['site_name'] ?? '', ENT_QUOTES, 'UTF-8') ?>">
                        </div>
                        <div class="mb-3">
                            <label class="form-label">OTP URL</label>
                            <input type="url" name="otp_url" class="form-control" required value="<?= htmlspecialchars($editInterfaceRow['otp_url'] ?? '', ENT_QUOTES, 'UTF-8') ?>">
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Helpline</label>
                            <input type="text" name="helpline" class="form-control" required value="<?= htmlspecialchars($editInterfaceRow['helpline'] ?? '', ENT_QUOTES, 'UTF-8') ?>">
                        </div>
                        <button class="btn btn-primary w-100" type="submit">
                            <?= $editInterfaceRow ? 'Update' : 'Create' ?>
                        </button>
                    </form>
                </div>
                <div class="col-lg-7">
                    <?php if (!$interfaceEntries): ?>
                        <div class="alert alert-info mb-0">No interface records found.</div>
                    <?php else: ?>
                        <div class="table-responsive">
                            <table class="table align-middle">
                                <thead>
                                    <tr>
                                        <th>ID</th>
                                        <th>Site name</th>
                                        <th>OTP URL</th>
                                        <th>Helpline</th>
                                        <th>Actions</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($interfaceEntries as $entry): ?>
                                        <tr>
                                            <td><?= (int)$entry['id'] ?></td>
                                            <td><?= htmlspecialchars($entry['site_name'], ENT_QUOTES, 'UTF-8') ?></td>
                                            <td><?= htmlspecialchars($entry['otp_url'], ENT_QUOTES, 'UTF-8') ?></td>
                                            <td><?= htmlspecialchars($entry['helpline'], ENT_QUOTES, 'UTF-8') ?></td>
                                            <td class="d-flex gap-2">
                                                <a class="btn btn-sm btn-outline-secondary" href="<?= htmlspecialchars(BASE_PATH, ENT_QUOTES, 'UTF-8') ?>/superadmin/settings.php?edit_interface_id=<?= (int)$entry['id'] ?>">Edit</a>
                                                <form method="post" onsubmit="return confirm('Delete this entry?')">
                                                    <input type="hidden" name="action" value="delete_interface">
                                                    <input type="hidden" name="id" value="<?= (int)$entry['id'] ?>">
                                                    <button class="btn btn-sm btn-outline-danger" type="submit">Delete</button>
                                                </form>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <div class="card p-4 mt-4">
            <h2 class="h6 text-uppercase text-muted mb-3">Reset</h2>
            <div class="d-flex flex-wrap gap-2">
                <form method="post" onsubmit="return confirm('Reset guesses?');">
                    <input type="hidden" name="action" value="reset_guesses">
                    <button class="btn btn-outline-danger" type="submit">Reset Guesses</button>
                </form>
                <form method="post" onsubmit="return confirm('Reset questions and guesses?');">
                    <input type="hidden" name="action" value="reset_questions">
                    <button class="btn btn-outline-danger" type="submit">Reset Questions</button>
                </form>
                <form method="post" onsubmit="return confirm('Reset balance (recharge)?');">
                    <input type="hidden" name="action" value="reset_balance">
                    <button class="btn btn-outline-danger" type="submit">Reset Balance</button>
                </form>
                <form method="post" onsubmit="return confirm('Clear all correct answers?');">
                    <input type="hidden" name="action" value="reset_answer">
                    <button class="btn btn-outline-warning" type="submit">Reset Answer</button>
                </form>
                <form method="post" onsubmit="return confirm('Reset options?');">
                    <input type="hidden" name="action" value="reset_options">
                    <button class="btn btn-outline-danger" type="submit">Reset Options</button>
                </form>
                <form method="post" onsubmit="return confirm('Reset users (keep admin/superadmin)?');">
                    <input type="hidden" name="action" value="reset_users">
                    <button class="btn btn-outline-danger" type="submit">Reset Users</button>
                </form>
                <form method="post" onsubmit="return confirm('Super clean EVERYTHING except admin/superadmin users?');">
                    <input type="hidden" name="action" value="super_clean">
                    <button class="btn btn-danger" type="submit">Super Clean</button>
                </form>
            </div>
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
