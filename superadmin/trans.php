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

function set_popup_flash(string $message): void
{
    $_SESSION['popup_success'] = $message;
}

function take_popup_flash(): ?string
{
    if (empty($_SESSION['popup_success'])) {
        return null;
    }
    $message = $_SESSION['popup_success'];
    unset($_SESSION['popup_success']);
    return $message;
}

function set_modal_flash(array $data): void
{
    $_SESSION['modal_recharge'] = $data;
}

function take_modal_flash(): ?array
{
    if (empty($_SESSION['modal_recharge'])) {
        return null;
    }
    $data = $_SESSION['modal_recharge'];
    unset($_SESSION['modal_recharge']);
    return $data;
}

$editId = (int)($_GET['edit_id'] ?? 0);
$search = trim($_GET['q'] ?? '');
$statusFilter = trim($_GET['status'] ?? '');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    try {
        if ($action === 'add_recharge') {
            $mobile = trim($_POST['mobile'] ?? '');
            $amount = (float)($_POST['amount'] ?? 0);
            if (!preg_match('/^\d{11}$/', $mobile)) {
                throw new RuntimeException('Enter a valid 11-digit mobile number.');
            }
            if ($amount <= 0) {
                throw new RuntimeException('Enter a valid amount.');
            }
            $stmt = $pdo->prepare('SELECT id FROM users WHERE mobile = ? LIMIT 1');
            $stmt->execute([$mobile]);
            $userId = (int)($stmt->fetchColumn() ?? 0);
            if ($userId <= 0) {
                $_SESSION['pending_recharge'] = [
                    'mobile' => $mobile,
                    'amount' => $amount,
                ];
                set_modal_flash([
                    'title' => 'New User',
                    'message' => 'User not found. Do you want to register this mobile and add recharge?',
                ]);
            } else {
                $pdo->beginTransaction();
                $stmt = $pdo->prepare('INSERT INTO recharge (user_id, amount, tnx_num, status) VALUES (?, ?, ?, 1)');
                $stmt->execute([$userId, $amount, 'ADMIN']);
                $pdo->commit();
                flash('Recharge added.');
                set_popup_flash('Recharge added successfully.');
            }
        } elseif ($action === 'confirm_new_user_recharge') {
            $data = $_SESSION['pending_recharge'] ?? null;
            if (!$data) {
                throw new RuntimeException('No pending recharge.');
            }
            $pdo->beginTransaction();
            $stmt = $pdo->prepare('INSERT INTO users (mobile, role, status) VALUES (?, 3, 1)');
            $stmt->execute([$data['mobile']]);
            $userId = (int)$pdo->lastInsertId();
            $stmt = $pdo->prepare('INSERT INTO recharge (user_id, amount, tnx_num, status) VALUES (?, ?, ?, 1)');
            $stmt->execute([$userId, (float)$data['amount'], 'ADMIN']);
            $pdo->commit();
            unset($_SESSION['pending_recharge']);
            flash('User created and recharge added.');
            set_popup_flash('User created and recharge added successfully.');
        } elseif ($action === 'accept') {
            $id = (int)($_POST['id'] ?? 0);
            $stmt = $pdo->prepare('UPDATE recharge SET status = 1 WHERE id = ?');
            $stmt->execute([$id]);
            flash('Recharge accepted.');
        } elseif ($action === 'reject') {
            $id = (int)($_POST['id'] ?? 0);
            $stmt = $pdo->prepare('UPDATE recharge SET status = 2 WHERE id = ?');
            $stmt->execute([$id]);
            flash('Recharge rejected.');
        } elseif ($action === 'update') {
            $id = (int)($_POST['id'] ?? 0);
            $amount = (float)($_POST['amount'] ?? 0);
            $tnxNum = trim($_POST['tnx_num'] ?? '');
            $status = (int)($_POST['status'] ?? 0);
            if ($amount <= 0 || $tnxNum === '') {
                throw new RuntimeException('Amount and transaction number are required.');
            }
            $stmt = $pdo->prepare('UPDATE recharge SET amount = ?, tnx_num = ?, status = ? WHERE id = ?');
            $stmt->execute([$amount, $tnxNum, $status, $id]);
            flash('Recharge updated.');
        }
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        flash('Action failed: ' . $e->getMessage(), 'danger');
    }
    header('Location: ' . BASE_PATH . '/superadmin/trans.php');
    exit;
}

$flash = take_flash();
$modalRecharge = take_modal_flash();
$popupSuccess = take_popup_flash();
$conditions = [];
$params = [];
if ($search !== '') {
    $conditions[] = '(u.mobile LIKE ? OR r.tnx_num LIKE ? OR r.id = ? OR r.amount = ?)';
    $params[] = '%' . $search . '%';
    $params[] = '%' . $search . '%';
    $params[] = (int)$search;
    $params[] = (float)$search;
}
if ($statusFilter !== '') {
    $conditions[] = 'r.status = ?';
    $params[] = (int)$statusFilter;
}
$whereSql = $conditions ? ('WHERE ' . implode(' AND ', $conditions)) : '';

$stmt = $pdo->prepare("
    SELECT r.*, u.mobile
    FROM recharge r
    LEFT JOIN users u ON u.id = r.user_id
    $whereSql
    ORDER BY r.created_at DESC
");
$stmt->execute($params);
$entries = $stmt->fetchAll();
$editRow = null;
if ($editId) {
    $stmt = $pdo->prepare('SELECT * FROM recharge WHERE id = ?');
    $stmt->execute([$editId]);
    $editRow = $stmt->fetch();
}
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Recharge Transactions</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Manrope:wght@400;600;700&display=swap" rel="stylesheet">
    <style>
        body {
            font-family: "Manrope", sans-serif;
            background: linear-gradient(120deg, #f8fafc, #e0e7ff);
            min-height: 100vh;
        }
        .card {
            border: 0;
            box-shadow: 0 16px 30px rgba(15, 23, 42, 0.1);
        }
        .glass {
            background: rgba(255, 255, 255, 0.88);
            backdrop-filter: blur(10px);
        }
    </style>
</head>
<body>
    <nav class="navbar navbar-expand-lg bg-white border-bottom">
        <div class="container-fluid">
            <span class="navbar-brand fw-bold">Recharge Transactions</span>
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

        <div class="row g-4">
            <div class="col-lg-4">
                <div class="card p-4">
                    <h2 class="h6 text-uppercase text-muted mb-3">Edit Recharge</h2>
                    <?php if (!$editRow): ?>
                        <div class="text-muted">Select a recharge to edit.</div>
                    <?php else: ?>
                        <form method="post">
                            <input type="hidden" name="action" value="update">
                            <input type="hidden" name="id" value="<?= (int)$editRow['id'] ?>">
                            <div class="mb-2">
                                <label class="form-label">Amount</label>
                                <input type="number" step="0.01" min="0" name="amount" class="form-control" value="<?= htmlspecialchars((string)$editRow['amount'], ENT_QUOTES, 'UTF-8') ?>" required>
                            </div>
                            <div class="mb-2">
                                <label class="form-label">Transaction No</label>
                                <input type="text" name="tnx_num" class="form-control" value="<?= htmlspecialchars($editRow['tnx_num'], ENT_QUOTES, 'UTF-8') ?>" required>
                            </div>
                            <div class="mb-3">
                                <label class="form-label">Status</label>
                                <select name="status" class="form-select">
                                    <option value="0" <?= ((int)$editRow['status'] === 0) ? 'selected' : '' ?>>Pending</option>
                                    <option value="1" <?= ((int)$editRow['status'] === 1) ? 'selected' : '' ?>>Accepted</option>
                                    <option value="2" <?= ((int)$editRow['status'] === 2) ? 'selected' : '' ?>>Rejected</option>
                                </select>
                            </div>
                            <button class="btn btn-primary w-100" type="submit">Save</button>
                        </form>
                    <?php endif; ?>
                </div>
            </div>
            <div class="col-lg-8">
                <div class="card p-4 mb-4">
                    <h2 class="h6 text-uppercase text-muted mb-3">Recharge</h2>
                    <form method="post" class="row g-3">
                        <input type="hidden" name="action" value="add_recharge">
                        <div class="col-md-5">
                            <label class="form-label">Mobile (11 digits)</label>
                            <input type="text" name="mobile" class="form-control" required minlength="11" maxlength="11" pattern="\d{11}" inputmode="numeric">
                        </div>
                        <div class="col-md-5">
                            <label class="form-label">Amount</label>
                            <input type="number" step="0.01" min="0" name="amount" class="form-control" required>
                        </div>
                        <div class="col-md-2 d-grid">
                            <label class="form-label invisible">Add</label>
                            <button class="btn btn-primary" type="submit">Add</button>
                        </div>
                    </form>
                </div>
                <div class="card p-4">
                    <h2 class="h6 text-uppercase text-muted mb-3">All Recharges</h2>
                    <form method="get" class="row g-2 align-items-end mb-3" id="transFilterForm">
                        <div class="col-md-6">
                            <label class="form-label">Search</label>
                            <input type="text" name="q" class="form-control" placeholder="User mobile, txn, or ID" value="<?= htmlspecialchars($search, ENT_QUOTES, 'UTF-8') ?>">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Status</label>
                            <select name="status" class="form-select">
                                <option value="">All</option>
                                <option value="1" <?= ($statusFilter === '1') ? 'selected' : '' ?>>Accepted</option>
                                <option value="0" <?= ($statusFilter === '0') ? 'selected' : '' ?>>Pending</option>
                                <option value="2" <?= ($statusFilter === '2') ? 'selected' : '' ?>>Rejected</option>
                            </select>
                        </div>
                    </form>
                    <?php if (!$entries): ?>
                        <div class="alert alert-info mb-0">No recharge records found.</div>
                    <?php else: ?>
                        <?php
                        $rechargeTotal = 0.0;
                        foreach ($entries as $entry) {
                            $rechargeTotal += (float)$entry['amount'];
                        }
                        ?>
                        <div class="table-responsive">
                            <table class="table align-middle">
                                <thead>
                                    <tr>
                                        <th>ID</th>
                                        <th>User</th>
                                        <th>Amount</th>
                                        <th>Txn</th>
                                        <th>Status</th>
                                        <th>Created</th>
                                        <th>Actions</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($entries as $entry): ?>
                                        <tr>
                                            <td><?= (int)$entry['id'] ?></td>
                                            <td><?= htmlspecialchars($entry['mobile'] ?? 'Unknown', ENT_QUOTES, 'UTF-8') ?></td>
                                            <td><?= number_format((float)$entry['amount'], 2) ?></td>
                                            <td><?= htmlspecialchars($entry['tnx_num'], ENT_QUOTES, 'UTF-8') ?></td>
                                            <td>
                                                <?php
                                                $status = (int)$entry['status'];
                                                echo $status === 1 ? 'Accepted' : ($status === 2 ? 'Rejected' : 'Pending');
                                                ?>
                                            </td>
                                            <td><?= htmlspecialchars($entry['created_at'] ?? '', ENT_QUOTES, 'UTF-8') ?></td>
                                            <td class="d-flex gap-2">
                                                <?php if ((int)$entry['status'] !== 1): ?>
                                                    <form method="post">
                                                        <input type="hidden" name="action" value="accept">
                                                        <input type="hidden" name="id" value="<?= (int)$entry['id'] ?>">
                                                        <button class="btn btn-sm btn-outline-success" type="submit">Accept</button>
                                                    </form>
                                                <?php endif; ?>
                                                <form method="post">
                                                    <input type="hidden" name="action" value="reject">
                                                    <input type="hidden" name="id" value="<?= (int)$entry['id'] ?>">
                                                    <button class="btn btn-sm btn-outline-danger" type="submit">Reject</button>
                                                </form>
                                                <a class="btn btn-sm btn-outline-secondary" href="<?= htmlspecialchars(BASE_PATH, ENT_QUOTES, 'UTF-8') ?>/superadmin/trans.php?edit_id=<?= (int)$entry['id'] ?>">Edit</a>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                    <tr class="table-light fw-semibold">
                                        <td colspan="2">Total</td>
                                        <td><?= number_format($rechargeTotal, 2) ?></td>
                                        <td colspan="4"></td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>

    <?php if ($modalRecharge): ?>
        <div class="modal fade" id="newUserRechargeModal" tabindex="-1" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered">
                <div class="modal-content glass">
                    <form method="post">
                        <input type="hidden" name="action" value="confirm_new_user_recharge">
                        <div class="modal-header">
                            <h5 class="modal-title"><?= htmlspecialchars($modalRecharge['title'], ENT_QUOTES, 'UTF-8') ?></h5>
                            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                        </div>
                        <div class="modal-body">
                            <p class="text-muted"><?= htmlspecialchars($modalRecharge['message'], ENT_QUOTES, 'UTF-8') ?></p>
                        </div>
                        <div class="modal-footer">
                            <button type="submit" class="btn btn-primary">OK</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    <?php endif; ?>
    <?php if ($popupSuccess): ?>
        <div class="modal fade" id="successRechargeModal" tabindex="-1" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered">
                <div class="modal-content glass">
                    <div class="modal-header">
                        <h5 class="modal-title">Success</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body">
                        <?= htmlspecialchars($popupSuccess, ENT_QUOTES, 'UTF-8') ?>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-primary" data-bs-dismiss="modal">OK</button>
                    </div>
                </div>
            </div>
        </div>
    <?php endif; ?>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        const form = document.getElementById('transFilterForm');
        const searchInput = form.querySelector('input[name="q"]');
        const statusSelect = form.querySelector('select[name="status"]');
        let searchTimer = null;

        searchInput.addEventListener('input', () => {
            clearTimeout(searchTimer);
            searchTimer = setTimeout(() => form.submit(), 300);
        });
        statusSelect.addEventListener('change', () => form.submit());
    </script>
    <?php if ($modalRecharge): ?>
        <script>
            const newUserModal = new bootstrap.Modal(document.getElementById('newUserRechargeModal'));
            newUserModal.show();
        </script>
    <?php endif; ?>
    <?php if ($popupSuccess): ?>
        <script>
            const successModal = new bootstrap.Modal(document.getElementById('successRechargeModal'));
            successModal.show();
        </script>
    <?php endif; ?>
</body>
</html>
