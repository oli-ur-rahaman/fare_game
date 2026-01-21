<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/db.php';

$pdo = db();
$error = '';
$success = '';
$activeTab = 'login';

function set_user_session(int $userId, int $role): void
{
    $_SESSION['user_id'] = $userId;
    $_SESSION['role'] = $role;
}

function fetch_interface_settings(PDO $pdo): array
{
    $stmt = $pdo->query('SELECT site_name, otp_url FROM interface ORDER BY id DESC LIMIT 1');
    $row = $stmt->fetch();
    return [
        'site_name' => $row['site_name'] ?? 'Fare Game',
        'otp_url' => $row['otp_url'] ?? '',
    ];
}

function send_otp_request(string $otpUrl, string $siteName, string $mobile, string $otp): void
{
    if ($otpUrl === '') {
        return;
    }
    $message = 'Your ' . $siteName . ' OTP is ' . $otp;
    $url = $otpUrl . '&mobileNo=+88' . $mobile . '&message=' . urlencode($message);
    @file_get_contents($url);
}

function is_valid_mobile(string $mobile): bool
{
    return (bool)preg_match('/^\d{11}$/', $mobile);
}

$stmt = $pdo->prepare('SELECT setting_value FROM app_settings WHERE setting_key = ? LIMIT 1');
$stmt->execute(['login_mode']);
$loginMode = $stmt->fetchColumn() ?: 'formal';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    $settings = fetch_interface_settings($pdo);

    try {
        if ($loginMode === 'aggressive') {
            if ($action === 'aggressive_send') {
                $mobile = trim($_POST['mobile'] ?? '');
                if (!is_valid_mobile($mobile)) {
                    throw new RuntimeException('Enter a valid 11-digit mobile number.');
                }
                $stmt = $pdo->prepare('SELECT id, role FROM users WHERE mobile = ? LIMIT 1');
                $stmt->execute([$mobile]);
                $user = $stmt->fetch();
                if ($user) {
                    $userId = (int)$user['id'];
                    $role = (int)$user['role'];
                } else {
                    $stmt = $pdo->prepare('INSERT INTO users (mobile, role, status) VALUES (?, 3, 1)');
                    $stmt->execute([$mobile]);
                    $userId = (int)$pdo->lastInsertId();
                    $role = 3;
                }
                $otp = (string)random_int(1000, 9999);
                $stmt = $pdo->prepare('UPDATE users SET otp = ? WHERE id = ?');
                $stmt->execute([$otp, $userId]);
                $_SESSION['pending_otp_id'] = $userId;
                send_otp_request($settings['otp_url'], $settings['site_name'], $mobile, $otp);
                $success = 'OTP sent. Please verify to login.';
            } elseif ($action === 'aggressive_verify') {
                $otp = trim($_POST['otp'] ?? '');
                $pendingId = (int)($_SESSION['pending_otp_id'] ?? 0);
                if ($pendingId <= 0) {
                    throw new RuntimeException('OTP session expired. Please send OTP again.');
                }
                $stmt = $pdo->prepare('SELECT id, role, otp FROM users WHERE id = ? LIMIT 1');
                $stmt->execute([$pendingId]);
                $user = $stmt->fetch();
                if (!$user || $user['otp'] !== $otp) {
                    throw new RuntimeException('Invalid OTP.');
                }
                $stmt = $pdo->prepare('UPDATE users SET otp = NULL WHERE id = ?');
                $stmt->execute([(int)$user['id']]);
                unset($_SESSION['pending_otp_id']);
                set_user_session((int)$user['id'], (int)$user['role']);
                if ((int)$user['role'] === 1) {
                    header('Location: ' . BASE_PATH . '/superadmin/index.php');
                } elseif ((int)$user['role'] === 2) {
                    header('Location: ' . BASE_PATH . '/admin/index.php');
                } else {
                    header('Location: ' . BASE_PATH . '/index.php');
                }
                exit;
            }
        } elseif ($action === 'login_password') {
            $mobile = trim($_POST['mobile'] ?? '');
            $password = trim($_POST['password'] ?? '');
            $activeTab = 'login';

            $stmt = $pdo->prepare('SELECT id, role, password_hash FROM users WHERE mobile = ? LIMIT 1');
            $stmt->execute([$mobile]);
            $user = $stmt->fetch();
            if (!$user) {
                $error = 'You are not registered. Do you want to register?';
                $activeTab = 'register';
            } elseif (empty($user['password_hash']) || !password_verify($password, $user['password_hash'])) {
                $error = 'Invalid mobile or password.';
            } else {
                set_user_session((int)$user['id'], (int)$user['role']);
                if ((int)$user['role'] === 1) {
                    header('Location: ' . BASE_PATH . '/superadmin/index.php');
                } elseif ((int)$user['role'] === 2) {
                    header('Location: ' . BASE_PATH . '/admin/index.php');
                } else {
                    header('Location: ' . BASE_PATH . '/index.php');
                }
                exit;
            }
        } elseif ($action === 'register_send_otp') {
            $mobile = trim($_POST['mobile'] ?? '');
            $activeTab = 'register';
            if (!is_valid_mobile($mobile)) {
                throw new RuntimeException('Enter a valid 11-digit mobile number.');
            }
            $stmt = $pdo->prepare('SELECT id FROM users WHERE mobile = ? LIMIT 1');
            $stmt->execute([$mobile]);
            if ($stmt->fetchColumn()) {
                throw new RuntimeException('Mobile number already exists. Please use another number.');
            }
            $otp = (string)random_int(1000, 9999);
            $stmt = $pdo->prepare('INSERT INTO users (mobile, otp, role, status) VALUES (?, ?, 3, 1)');
            $stmt->execute([$mobile, $otp]);
            $_SESSION['pending_register_id'] = (int)$pdo->lastInsertId();
            send_otp_request($settings['otp_url'], $settings['site_name'], $mobile, $otp);
            $success = 'OTP sent. Please verify to complete registration.';
        } elseif ($action === 'register_verify') {
            $activeTab = 'register';
            $otp = trim($_POST['otp'] ?? '');
            $password = trim($_POST['password'] ?? '');
            $pendingId = (int)($_SESSION['pending_register_id'] ?? 0);
            if ($pendingId <= 0) {
                throw new RuntimeException('Registration session expired. Please send OTP again.');
            }
            $stmt = $pdo->prepare('SELECT id, otp FROM users WHERE id = ? LIMIT 1');
            $stmt->execute([$pendingId]);
            $user = $stmt->fetch();
            if (!$user || $user['otp'] !== $otp) {
                throw new RuntimeException('Invalid OTP.');
            }
            $hash = password_hash($password, PASSWORD_DEFAULT);
            $stmt = $pdo->prepare('UPDATE users SET password_hash = ?, otp = NULL WHERE id = ?');
            $stmt->execute([$hash, $pendingId]);
            unset($_SESSION['pending_register_id']);
            $success = 'Registration complete. Please login.';
            $activeTab = 'login';
        } elseif ($action === 'otp_send') {
            $mobile = trim($_POST['mobile'] ?? '');
            $activeTab = 'otp';
            if (!is_valid_mobile($mobile)) {
                throw new RuntimeException('Enter a valid 11-digit mobile number.');
            }
            $stmt = $pdo->prepare('SELECT id, role FROM users WHERE mobile = ? LIMIT 1');
            $stmt->execute([$mobile]);
            $user = $stmt->fetch();
            if (!$user) {
                throw new RuntimeException('Mobile number not found. Please register first.');
            }
            $otp = (string)random_int(1000, 9999);
            $stmt = $pdo->prepare('UPDATE users SET otp = ? WHERE id = ?');
            $stmt->execute([$otp, (int)$user['id']]);
            $_SESSION['pending_otp_id'] = (int)$user['id'];
            send_otp_request($settings['otp_url'], $settings['site_name'], $mobile, $otp);
            $success = 'OTP sent. Please verify to login.';
        } elseif ($action === 'otp_verify') {
            $activeTab = 'otp';
            $otp = trim($_POST['otp'] ?? '');
            $pendingId = (int)($_SESSION['pending_otp_id'] ?? 0);
            if ($pendingId <= 0) {
                throw new RuntimeException('OTP session expired. Please send OTP again.');
            }
            $stmt = $pdo->prepare('SELECT id, role, otp FROM users WHERE id = ? LIMIT 1');
            $stmt->execute([$pendingId]);
            $user = $stmt->fetch();
            if (!$user || $user['otp'] !== $otp) {
                throw new RuntimeException('Invalid OTP.');
            }
            $stmt = $pdo->prepare('UPDATE users SET otp = NULL WHERE id = ?');
            $stmt->execute([(int)$user['id']]);
            unset($_SESSION['pending_otp_id']);
            set_user_session((int)$user['id'], (int)$user['role']);
            if ((int)$user['role'] === 1) {
                header('Location: ' . BASE_PATH . '/superadmin/index.php');
            } elseif ((int)$user['role'] === 2) {
                header('Location: ' . BASE_PATH . '/admin/index.php');
            } else {
                header('Location: ' . BASE_PATH . '/index.php');
            }
            exit;
        }
    } catch (Throwable $e) {
        $error = $e->getMessage();
    }
}
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Fare Game Login</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Manrope:wght@400;600;700&display=swap" rel="stylesheet">
    <style>
        body {
            font-family: "Manrope", sans-serif;
            background: radial-gradient(circle at 20% 20%, #f1f5ff, #fff1f2);
            min-height: 100vh;
        }
        .card {
            border: 0;
            box-shadow: 0 20px 40px rgba(30, 41, 59, 0.12);
        }
        .brand {
            letter-spacing: 0.08em;
            text-transform: uppercase;
            font-size: 0.75rem;
            color: #64748b;
        }
    </style>
</head>
<body class="d-flex align-items-center">
    <div class="container">
        <div class="row justify-content-center">
            <div class="col-md-6 col-lg-4">
                <div class="card p-4">
                    <div class="mb-3">
                        <div class="brand">Fare Game</div>
                        <h1 class="h4 fw-bold mt-2"><?= $loginMode === 'aggressive' ? 'Login' : 'Account' ?></h1>
                    </div>
                    <?php if ($error): ?>
                        <div class="alert alert-danger"><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?></div>
                    <?php endif; ?>
                    <?php if ($success): ?>
                        <div class="alert alert-success"><?= htmlspecialchars($success, ENT_QUOTES, 'UTF-8') ?></div>
                    <?php endif; ?>
                    <?php if ($loginMode === 'aggressive'): ?>
                        <form method="post">
                            <input type="hidden" name="action" value="aggressive_send">
                            <div class="mb-3">
                                <label class="form-label">Mobile (11 digits)</label>
                                <input type="text" name="mobile" class="form-control" required>
                            </div>
                            <button type="submit" class="btn btn-outline-primary w-100">Send OTP</button>
                        </form>
                        <form method="post" class="mt-3">
                            <input type="hidden" name="action" value="aggressive_verify">
                            <div class="mb-3">
                                <label class="form-label">OTP</label>
                                <input type="text" name="otp" class="form-control" required>
                            </div>
                            <button type="submit" class="btn btn-primary w-100">Verify & Login</button>
                        </form>
                    <?php else: ?>
                        <ul class="nav nav-tabs mb-3" role="tablist">
                            <li class="nav-item" role="presentation">
                                <button class="nav-link <?= $activeTab === 'register' ? 'active' : '' ?>" id="register-tab" data-bs-toggle="tab" data-bs-target="#register-pane" type="button" role="tab">Register</button>
                            </li>
                            <li class="nav-item" role="presentation">
                                <button class="nav-link <?= $activeTab === 'login' ? 'active' : '' ?>" id="login-tab" data-bs-toggle="tab" data-bs-target="#login-pane" type="button" role="tab">Login</button>
                            </li>
                            <li class="nav-item" role="presentation">
                                <button class="nav-link <?= $activeTab === 'otp' ? 'active' : '' ?>" id="otp-tab" data-bs-toggle="tab" data-bs-target="#otp-pane" type="button" role="tab">OTP Login</button>
                            </li>
                        </ul>
                        <div class="tab-content">
                            <div class="tab-pane fade <?= $activeTab === 'register' ? 'show active' : '' ?>" id="register-pane" role="tabpanel">
                                <form method="post">
                                    <input type="hidden" name="action" value="register_send_otp">
                                    <div class="mb-3">
                                        <label class="form-label">Mobile</label>
                                        <input type="text" name="mobile" class="form-control" required>
                                    </div>
                                    <button type="submit" class="btn btn-outline-primary w-100">Send OTP</button>
                                </form>
                                <form method="post" class="mt-3">
                                    <input type="hidden" name="action" value="register_verify">
                                    <div class="mb-3">
                                        <label class="form-label">OTP</label>
                                        <input type="text" name="otp" class="form-control" required>
                                    </div>
                                    <div class="mb-3">
                                        <label class="form-label">Password</label>
                                        <input type="password" name="password" class="form-control" required>
                                    </div>
                                    <button type="submit" class="btn btn-primary w-100">Verify & Register</button>
                                </form>
                            </div>
                            <div class="tab-pane fade <?= $activeTab === 'login' ? 'show active' : '' ?>" id="login-pane" role="tabpanel">
                                <form method="post">
                                    <input type="hidden" name="action" value="login_password">
                                    <div class="mb-3">
                                        <label class="form-label">Mobile</label>
                                        <input type="text" name="mobile" class="form-control" required>
                                    </div>
                                    <div class="mb-3">
                                        <label class="form-label">Password</label>
                                        <input type="password" name="password" class="form-control" required>
                                    </div>
                                    <button type="submit" class="btn btn-primary w-100">Sign in</button>
                                </form>
                            </div>
                            <div class="tab-pane fade <?= $activeTab === 'otp' ? 'show active' : '' ?>" id="otp-pane" role="tabpanel">
                                <form method="post">
                                    <input type="hidden" name="action" value="otp_send">
                                    <div class="mb-3">
                                        <label class="form-label">Mobile</label>
                                        <input type="text" name="mobile" class="form-control" required>
                                    </div>
                                    <button type="submit" class="btn btn-outline-primary w-100">Send OTP</button>
                                </form>
                                <form method="post" class="mt-3">
                                    <input type="hidden" name="action" value="otp_verify">
                                    <div class="mb-3">
                                        <label class="form-label">OTP</label>
                                        <input type="text" name="otp" class="form-control" required>
                                    </div>
                                    <button type="submit" class="btn btn-primary w-100">Verify & Login</button>
                                </form>
                            </div>
                        </div>
                    <?php endif; ?>
                    <div class="small text-muted mt-3">Superadmin uses the fixed mobile/OTP until OTP API is ready.</div>
                </div>
            </div>
        </div>
    </div>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
