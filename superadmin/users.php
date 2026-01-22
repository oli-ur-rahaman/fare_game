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

$editId = (int)($_GET['edit_id'] ?? 0);
$editUser = null;
if ($editId > 0) {
    $stmt = $pdo->prepare('SELECT id, mobile, role, status, bkash FROM users WHERE id = ?');
    $stmt->execute([$editId]);
    $editUser = $stmt->fetch();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    try {
        if ($action === 'create_user') {
            $mobile = trim($_POST['mobile'] ?? '');
            $role = (int)($_POST['role'] ?? 3);
            $status = (int)($_POST['status'] ?? 1);
            $bkash = trim($_POST['bkash'] ?? '');
            $password = trim($_POST['password'] ?? '');

            if (!preg_match('/^\d{11}$/', $mobile)) {
                throw new RuntimeException('Enter a valid 11-digit mobile number.');
            }
            $stmt = $pdo->prepare('SELECT id FROM users WHERE mobile = ? LIMIT 1');
            $stmt->execute([$mobile]);
            if ($stmt->fetchColumn()) {
                throw new RuntimeException('Mobile number already exists.');
            }

            $hash = $password !== '' ? password_hash($password, PASSWORD_DEFAULT) : null;
            $stmt = $pdo->prepare('INSERT INTO users (mobile, role, status, bkash, password_hash) VALUES (?, ?, ?, ?, ?)');
            $stmt->execute([$mobile, $role, $status, $bkash, $hash]);
            flash('User created.');
        } elseif ($action === 'update_user') {
            $id = (int)($_POST['id'] ?? 0);
            $mobile = trim($_POST['mobile'] ?? '');
            $role = (int)($_POST['role'] ?? 3);
            $status = (int)($_POST['status'] ?? 1);
            $bkash = trim($_POST['bkash'] ?? '');
            $password = trim($_POST['password'] ?? '');

            if ($id <= 0) {
                throw new RuntimeException('Invalid user.');
            }
            if (!preg_match('/^\d{11}$/', $mobile)) {
                throw new RuntimeException('Enter a valid 11-digit mobile number.');
            }
            $stmt = $pdo->prepare('SELECT id FROM users WHERE mobile = ? AND id <> ? LIMIT 1');
            $stmt->execute([$mobile, $id]);
            if ($stmt->fetchColumn()) {
                throw new RuntimeException('Mobile number already exists.');
            }

            if ($password !== '') {
                $hash = password_hash($password, PASSWORD_DEFAULT);
                $stmt = $pdo->prepare('UPDATE users SET mobile = ?, role = ?, status = ?, bkash = ?, password_hash = ? WHERE id = ?');
                $stmt->execute([$mobile, $role, $status, $bkash, $hash, $id]);
            } else {
                $stmt = $pdo->prepare('UPDATE users SET mobile = ?, role = ?, status = ?, bkash = ? WHERE id = ?');
                $stmt->execute([$mobile, $role, $status, $bkash, $id]);
            }
            flash('User updated.');
        } elseif ($action === 'delete_user') {
            $id = (int)($_POST['id'] ?? 0);
            if ($id <= 0) {
                throw new RuntimeException('Invalid user.');
            }
            $stmt = $pdo->prepare('SELECT role FROM users WHERE id = ?');
            $stmt->execute([$id]);
            $role = (int)($stmt->fetchColumn() ?? 0);
            if ($role === 1) {
                throw new RuntimeException('Superadmin cannot be deleted.');
            }

            $pdo->beginTransaction();
            $stmt = $pdo->prepare('SELECT id FROM guesses WHERE user_id = ?');
            $stmt->execute([$id]);
            $guessIds = $stmt->fetchAll(PDO::FETCH_COLUMN);
            if ($guessIds) {
                $inGuesses = implode(',', array_fill(0, count($guessIds), '?'));
                $pdo->prepare("DELETE FROM guess_item WHERE guess_id IN ($inGuesses)")->execute($guessIds);
                $pdo->prepare("DELETE FROM guess_val WHERE guess_id IN ($inGuesses)")->execute($guessIds);
                $pdo->prepare("DELETE FROM trans WHERE guess_id IN ($inGuesses)")->execute($guessIds);
            }
            $pdo->prepare('DELETE FROM guesses WHERE user_id = ?')->execute([$id]);
            $pdo->prepare('DELETE FROM recharge WHERE user_id = ?')->execute([$id]);
            $pdo->prepare('DELETE FROM users WHERE id = ?')->execute([$id]);
            $pdo->commit();
            flash('User deleted.');
        }
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        flash('Action failed: ' . $e->getMessage(), 'danger');
    }
    header('Location: ' . BASE_PATH . '/superadmin/users.php');
    exit;
}

$flash = take_flash();
$stmt = $pdo->query('
    SELECT u.id, u.mobile, u.role, u.status, u.bkash,
           COALESCE(r.total_recharge, 0) AS total_recharge,
           COALESCE(g.total_spent, 0) AS total_spent
    FROM users u
    LEFT JOIN (
        SELECT user_id, SUM(amount) AS total_recharge
        FROM recharge
        WHERE status = 1
        GROUP BY user_id
    ) r ON r.user_id = u.id
    LEFT JOIN (
        SELECT user_id, SUM(amount) AS total_spent
        FROM guess_val
        GROUP BY user_id
    ) g ON g.user_id = u.id
    ORDER BY u.id DESC
');
$users = $stmt->fetchAll();
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Users</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Manrope:wght@400;600;700&display=swap" rel="stylesheet">
    <style>
        body {
            font-family: "Manrope", sans-serif;
            background: linear-gradient(120deg, #f8fafc, #e0f2fe);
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
            <span class="navbar-brand fw-bold">Users</span>
            <div class="ms-auto d-flex gap-2">
                <a class="btn btn-outline-secondary btn-sm" href="#userForm">Add User</a>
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

        <div class="card p-4 mb-4">
            <div class="d-flex flex-wrap align-items-center justify-content-between gap-3">
                <div>
                    <div class="text-uppercase small text-muted">User Directory</div>
                    <div class="h5 fw-bold mb-0">All Users</div>
                </div>
            </div>
            <div class="table-responsive mt-3">
                <table class="table align-middle">
                    <thead>
                        <tr>
                            <th>SL</th>
                            <th>Mobile</th>
                            <th>Role</th>
                            <th>Status</th>
                            <th>Current Balance</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (!$users): ?>
                            <tr>
                                <td colspan="6" class="text-muted text-center">No users found.</td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($users as $index => $row): ?>
                                <?php
                                    $balance = (float)$row['total_recharge'] - (float)$row['total_spent'];
                                    $roleLabel = ((int)$row['role'] === 1) ? 'Superadmin' : (((int)$row['role'] === 2) ? 'Admin' : 'User');
                                    $statusLabel = ((int)$row['status'] === 1) ? 'Active' : 'Inactive';
                                ?>
                                <tr>
                                    <td><?= $index + 1 ?></td>
                                    <td><?= htmlspecialchars($row['mobile'], ENT_QUOTES, 'UTF-8') ?></td>
                                    <td><?= $roleLabel ?></td>
                                    <td><?= $statusLabel ?></td>
                                    <td><?= number_format($balance, 2) ?></td>
                                    <td class="d-flex gap-2">
                                        <a class="btn btn-sm btn-outline-secondary" href="<?= htmlspecialchars(BASE_PATH, ENT_QUOTES, 'UTF-8') ?>/superadmin/users.php?edit_id=<?= (int)$row['id'] ?>#userForm">Edit</a>
                                        <form method="post" onsubmit="return confirm('Delete this user and all related data?');">
                                            <input type="hidden" name="action" value="delete_user">
                                            <input type="hidden" name="id" value="<?= (int)$row['id'] ?>">
                                            <button class="btn btn-sm btn-outline-danger" type="submit">Delete</button>
                                        </form>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <div class="card p-4" id="userForm">
            <h2 class="h6 text-uppercase text-muted mb-3"><?= $editUser ? 'Edit User' : 'Add User' ?></h2>
            <form method="post">
                <?php if ($editUser): ?>
                    <input type="hidden" name="action" value="update_user">
                    <input type="hidden" name="id" value="<?= (int)$editUser['id'] ?>">
                <?php else: ?>
                    <input type="hidden" name="action" value="create_user">
                <?php endif; ?>
                <div class="row g-3">
                    <div class="col-md-4">
                        <label class="form-label">Mobile Number</label>
                        <input type="text" name="mobile" class="form-control" required minlength="11" maxlength="11" pattern="\d{11}" inputmode="numeric" value="<?= htmlspecialchars($editUser['mobile'] ?? '', ENT_QUOTES, 'UTF-8') ?>">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">Role</label>
                        <select name="role" class="form-select">
                            <option value="1" <?= ((int)($editUser['role'] ?? 3) === 1) ? 'selected' : '' ?>>Superadmin</option>
                            <option value="2" <?= ((int)($editUser['role'] ?? 3) === 2) ? 'selected' : '' ?>>Admin</option>
                            <option value="3" <?= ((int)($editUser['role'] ?? 3) === 3) ? 'selected' : '' ?>>User</option>
                        </select>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">Status</label>
                        <select name="status" class="form-select">
                            <option value="1" <?= ((int)($editUser['status'] ?? 1) === 1) ? 'selected' : '' ?>>Active</option>
                            <option value="0" <?= ((int)($editUser['status'] ?? 1) === 0) ? 'selected' : '' ?>>Inactive</option>
                        </select>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">Bkash (optional)</label>
                        <input type="text" name="bkash" class="form-control" value="<?= htmlspecialchars($editUser['bkash'] ?? '', ENT_QUOTES, 'UTF-8') ?>">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label"><?= $editUser ? 'New Password (optional)' : 'Password (optional)' ?></label>
                        <input type="password" name="password" class="form-control">
                    </div>
                </div>
                <div class="mt-3">
                    <button class="btn btn-primary" type="submit"><?= $editUser ? 'Update User' : 'Create User' ?></button>
                    <?php if ($editUser): ?>
                        <a class="btn btn-outline-secondary ms-2" href="<?= htmlspecialchars(BASE_PATH, ENT_QUOTES, 'UTF-8') ?>/superadmin/users.php#userForm">Cancel Edit</a>
                    <?php endif; ?>
                </div>
            </form>
        </div>
    </div>
</body>
</html>
