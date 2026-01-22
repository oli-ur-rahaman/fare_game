<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/db.php';

require_superadmin();
$pdo = db();

$boards = $pdo->query('SELECT * FROM board WHERE status = 1 ORDER BY id ASC')->fetchAll();
$questionsByBoard = [];
$optionsByQuestion = [];

if ($boards) {
    $boardIds = array_column($boards, 'id');
    $inBoards = implode(',', array_fill(0, count($boardIds), '?'));
    $stmt = $pdo->prepare("SELECT * FROM questions WHERE status = 1 AND board_id IN ($inBoards) ORDER BY id ASC");
    $stmt->execute($boardIds);
    $questions = $stmt->fetchAll();
    foreach ($questions as $question) {
        $questionsByBoard[$question['board_id']][] = $question;
    }

    if ($questions) {
        $questionIds = array_column($questions, 'id');
        $inQuestions = implode(',', array_fill(0, count($questionIds), '?'));
        $stmt = $pdo->prepare("SELECT * FROM options WHERE status = 1 AND question_id IN ($inQuestions) ORDER BY id ASC");
        $stmt->execute($questionIds);
        $options = $stmt->fetchAll();
        foreach ($options as $option) {
            $optionsByQuestion[$option['question_id']][] = $option;
        }
    }
}
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Question Paper Preview</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Manrope:wght@400;600;700&display=swap" rel="stylesheet">
    <style>
        body {
            font-family: "Manrope", sans-serif;
            background: linear-gradient(160deg, #f8fafc, #ecfeff);
        }
        .board-card {
            border: 0;
            box-shadow: 0 16px 36px rgba(15, 23, 42, 0.08);
        }
        .option-pill {
            background: #f1f5f9;
            border-radius: 999px;
            padding: 0.35rem 0.75rem;
            display: inline-block;
            margin: 0.25rem 0.25rem 0 0;
        }
    </style>
</head>
<body>
    <nav class="navbar navbar-expand-lg bg-white border-bottom">
        <div class="container-fluid">
            <span class="navbar-brand fw-bold">Question Paper</span>
            <div class="ms-auto d-flex gap-2">
                <a class="btn btn-outline-secondary btn-sm" href="<?= htmlspecialchars(BASE_PATH, ENT_QUOTES, 'UTF-8') ?>/profile.php">Profile</a>
                <a class="btn btn-outline-secondary btn-sm" href="<?= htmlspecialchars(BASE_PATH, ENT_QUOTES, 'UTF-8') ?>/superadmin/index.php">Back to Control</a>
            </div>
        </div>
    </nav>

    <div class="container py-4">
        <div class="d-flex justify-content-between align-items-center mb-4">
            <div>
                <div class="text-uppercase small text-muted">Preview</div>
                <h1 class="h4 fw-bold">Live Question Paper</h1>
            </div>
            <button class="btn btn-primary" onclick="window.print()">Print</button>
        </div>

        <?php if (!$boards): ?>
            <div class="alert alert-info">No active boards yet.</div>
        <?php endif; ?>

        <div class="row g-4">
            <?php foreach ($boards as $board): ?>
                <div class="col-lg-6">
                    <div class="card board-card p-4 h-100">
                        <h2 class="h5 fw-bold mb-3"><?= htmlspecialchars($board['name'], ENT_QUOTES, 'UTF-8') ?></h2>
                        <?php $boardQuestions = $questionsByBoard[$board['id']] ?? []; ?>
                        <?php if (!$boardQuestions): ?>
                            <p class="text-muted">No active questions for this board.</p>
                        <?php endif; ?>
                        <?php foreach ($boardQuestions as $index => $question): ?>
                            <div class="mb-3">
                                <div class="fw-semibold">Q<?= $index + 1 ?>. <?= htmlspecialchars($question['context'], ENT_QUOTES, 'UTF-8') ?></div>
                                <div class="small text-muted">Choices: <?= (int)$question['choice_number'] ?> · Factor: <?= htmlspecialchars((string)$question['factor'], ENT_QUOTES, 'UTF-8') ?></div>
                                <?php $opts = $optionsByQuestion[$question['id']] ?? []; ?>
                                <div class="mt-2">
                                    <?php foreach ($opts as $option): ?>
                                        <span class="option-pill"><?= htmlspecialchars($option['item'], ENT_QUOTES, 'UTF-8') ?></span>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    </div>
</body>
</html>
