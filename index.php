<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';

if (current_role() !== 3) {
    header('Location: ' . BASE_PATH . '/login.php');
    exit;
}
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Fare Game</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Manrope:wght@400;600;700&display=swap" rel="stylesheet">
    <style>
        body {
            font-family: "Manrope", sans-serif;
            background: linear-gradient(120deg, #ecfccb, #fef3c7);
            min-height: 100vh;
        }
        .card {
            border: 0;
            box-shadow: 0 16px 30px rgba(15, 23, 42, 0.1);
        }
    </style>
</head>
<body class="d-flex align-items-center">
    <div class="container">
        <div class="row justify-content-center">
            <div class="col-lg-6">
                <div class="card p-4 text-center">
                    <h1 class="h4 fw-bold">Player Area</h1>
                    <p class="text-muted mb-3">This area will host the guessing game for normal users.</p>
                    <div class="d-flex justify-content-center gap-2">
                        <a class="btn btn-primary" href="<?= htmlspecialchars(BASE_PATH, ENT_QUOTES, 'UTF-8') ?>/my_guess.php">My Guess</a>
                        <a class="btn btn-outline-secondary" href="<?= htmlspecialchars(BASE_PATH, ENT_QUOTES, 'UTF-8') ?>/profile.php">Profile</a>
                        <a class="btn btn-outline-danger" href="<?= htmlspecialchars(BASE_PATH, ENT_QUOTES, 'UTF-8') ?>/logout.php">Logout</a>
                    </div>
                </div>
            </div>
        </div>
    </div>
</body>
</html>
