<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $mobile = trim($_POST['mobile'] ?? '');
    $otp = trim($_POST['otp'] ?? '');
    if (login_user($mobile, $otp)) {
        $role = current_role();
        if ($role === 1) {
            header('Location: ' . BASE_PATH . '/superadmin/index.php');
        } elseif ($role === 2) {
            header('Location: ' . BASE_PATH . '/admin/index.php');
        } else {
            header('Location: ' . BASE_PATH . '/index.php');
        }
        exit;
    }
    $error = 'Invalid mobile or OTP.';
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
                        <h1 class="h4 fw-bold mt-2">Login</h1>
                    </div>
                    <?php if ($error): ?>
                        <div class="alert alert-danger"><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?></div>
                    <?php endif; ?>
                    <form method="post">
                        <div class="mb-3">
                            <label class="form-label">Mobile</label>
                            <input type="text" name="mobile" class="form-control" required>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">OTP</label>
                            <input type="password" name="otp" class="form-control" required>
                        </div>
                        <button type="submit" class="btn btn-primary w-100">Sign in</button>
                    </form>
                    <div class="small text-muted mt-3">Superadmin uses the fixed mobile/OTP until OTP API is ready.</div>
                </div>
            </div>
        </div>
    </div>
</body>
</html>
