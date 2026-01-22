<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/db.php';

require_superadmin();
header('Location: ' . BASE_PATH . '/superadmin/settings.php');
exit;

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

$editId = (int)($_GET['edit_id'] ?? 0);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    try {
        if ($action === 'create') {
            $siteName = trim($_POST['site_name'] ?? '');
            $otpUrl = trim($_POST['otp_url'] ?? '');
            $helpline = trim($_POST['helpline'] ?? '');
            $stmt = $pdo->prepare('INSERT INTO interface (site_name, otp_url, helpline) VALUES (?, ?, ?)');
            $stmt->execute([$siteName, $otpUrl, $helpline]);
            flash('Interface settings created.');
        } elseif ($action === 'update') {
            $id = (int)($_POST['id'] ?? 0);
            $siteName = trim($_POST['site_name'] ?? '');
            $otpUrl = trim($_POST['otp_url'] ?? '');
            $helpline = trim($_POST['helpline'] ?? '');
            $stmt = $pdo->prepare('UPDATE interface SET site_name = ?, otp_url = ?, helpline = ? WHERE id = ?');
            $stmt->execute([$siteName, $otpUrl, $helpline, $id]);
            flash('Interface settings updated.');
        } elseif ($action === 'delete') {
            $id = (int)($_POST['id'] ?? 0);
            $stmt = $pdo->prepare('DELETE FROM interface WHERE id = ?');
            $stmt->execute([$id]);
            flash('Interface settings deleted.');
        }
    } catch (Throwable $e) {
        flash('Action failed: ' . $e->getMessage(), 'danger');
    }
    header('Location: ' . BASE_PATH . '/superadmin/interface.php');
    exit;
}

$flash = take_flash();
$entries = $pdo->query('SELECT * FROM interface ORDER BY id DESC')->fetchAll();
$editRow = null;
if ($editId) {
    $stmt = $pdo->prepare('SELECT * FROM interface WHERE id = ?');
    $stmt->execute([$editId]);
    $editRow = $stmt->fetch();
}
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Interface Settings</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Manrope:wght@400;600;700&display=swap" rel="stylesheet">
    <style>
        body {
            font-family: "Manrope", sans-serif;
            background: linear-gradient(120deg, #f8fafc, #f1f5ff);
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
            <span class="navbar-brand fw-bold">Interface</span>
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

        <div class="row g-4">
            <div class="col-lg-5">
                <div class="card p-4">
                    <h2 class="h5 fw-bold mb-3"><?= $editRow ? 'Edit Interface' : 'Create Interface' ?></h2>
                    <form method="post">
                        <?php if ($editRow): ?>
                            <input type="hidden" name="action" value="update">
                            <input type="hidden" name="id" value="<?= (int)$editRow['id'] ?>">
                        <?php else: ?>
                            <input type="hidden" name="action" value="create">
                        <?php endif; ?>
                        <div class="mb-3">
                            <label class="form-label">Site name</label>
                            <input type="text" name="site_name" class="form-control" required value="<?= htmlspecialchars($editRow['site_name'] ?? '', ENT_QUOTES, 'UTF-8') ?>">
                        </div>
                        <div class="mb-3">
                            <label class="form-label">OTP URL</label>
                            <input type="url" name="otp_url" class="form-control" required value="<?= htmlspecialchars($editRow['otp_url'] ?? '', ENT_QUOTES, 'UTF-8') ?>">
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Helpline</label>
                            <input type="text" name="helpline" class="form-control" required value="<?= htmlspecialchars($editRow['helpline'] ?? '', ENT_QUOTES, 'UTF-8') ?>">
                        </div>
                        <button class="btn btn-primary w-100" type="submit">
                            <?= $editRow ? 'Update' : 'Create' ?>
                        </button>
                    </form>
                </div>
            </div>
            <div class="col-lg-7">
                <div class="card p-4">
                    <h2 class="h5 fw-bold mb-3">Saved Interfaces</h2>
                    <?php if (!$entries): ?>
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
                                    <?php foreach ($entries as $entry): ?>
                                        <tr>
                                            <td><?= (int)$entry['id'] ?></td>
                                            <td><?= htmlspecialchars($entry['site_name'], ENT_QUOTES, 'UTF-8') ?></td>
                                            <td><?= htmlspecialchars($entry['otp_url'], ENT_QUOTES, 'UTF-8') ?></td>
                                            <td><?= htmlspecialchars($entry['helpline'], ENT_QUOTES, 'UTF-8') ?></td>
                                            <td class="d-flex gap-2">
                                                <a class="btn btn-sm btn-outline-secondary" href="<?= htmlspecialchars(BASE_PATH, ENT_QUOTES, 'UTF-8') ?>/superadmin/interface.php?edit_id=<?= (int)$entry['id'] ?>">Edit</a>
                                                <form method="post" onsubmit="return confirm('Delete this entry?')">
                                                    <input type="hidden" name="action" value="delete">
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
    </div>
</body>
</html>
