<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';

logout_superadmin();
header('Location: ' . BASE_PATH . '/login.php');
exit;
