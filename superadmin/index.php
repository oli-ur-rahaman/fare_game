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

function set_flash_popup(string $message): void
{
    $_SESSION['flash_popup'] = $message;
}

function take_flash_popup(): ?string
{
    if (empty($_SESSION['flash_popup'])) {
        return null;
    }
    $message = $_SESSION['flash_popup'];
    unset($_SESSION['flash_popup']);
    return $message;
}

function take_post_guess_modal(): ?array
{
    if (empty($_SESSION['post_guess_modal'])) {
        return null;
    }
    $data = $_SESSION['post_guess_modal'];
    unset($_SESSION['post_guess_modal']);
    return $data;
}

function save_guess(PDO $pdo, int $userId, array $optionsByQuestion, array $amountsByQuestion): int
{
    $pdo->beginTransaction();
    $stmt = $pdo->prepare('INSERT INTO guesses (user_id) VALUES (?)');
    $stmt->execute([$userId]);
    $guessId = (int)$pdo->lastInsertId();

    $answeredCount = 0;
    foreach ($optionsByQuestion as $qid => $selectedOptions) {
        $qid = (int)$qid;
        $selectedOptions = array_values(array_filter(array_map('intval', (array)$selectedOptions)));
        if (!$selectedOptions) {
            continue;
        }
        $answeredCount++;

        $stmt = $pdo->prepare('SELECT id, choice_number, factor FROM questions WHERE id = ?');
        $stmt->execute([$qid]);
        $question = $stmt->fetch();
        if (!$question) {
            throw new RuntimeException('Invalid question selected.');
        }
        $choiceNumber = (int)$question['choice_number'];
        if ($choiceNumber > 0 && count($selectedOptions) !== $choiceNumber) {
            throw new RuntimeException('Please select the required number of options for each question.');
        }

        $amount = (float)($amountsByQuestion[$qid] ?? 0);
        if ($amount <= 0) {
            throw new RuntimeException('Please enter an amount for every answered question.');
        }

        $inOptions = implode(',', array_fill(0, count($selectedOptions), '?'));
        $params = array_merge([$qid], $selectedOptions);
        $stmt = $pdo->prepare("SELECT id FROM options WHERE question_id = ? AND id IN ($inOptions)");
        $stmt->execute($params);
        $validOptions = $stmt->fetchAll(PDO::FETCH_COLUMN);
        if (count($validOptions) !== count($selectedOptions)) {
            throw new RuntimeException('Invalid options selected.');
        }

        $factor = (float)$question['factor'];
        $factored = $amount * $factor;
        $stmt = $pdo->prepare('INSERT INTO guess_val (guess_id, question_id, user_id, amount, factored_amount) VALUES (?, ?, ?, ?, ?)');
        $stmt->execute([$guessId, $qid, $userId, $amount, $factored]);

        $stmt = $pdo->prepare('INSERT INTO guess_item (guess_id, question_id, options_id) VALUES (?, ?, ?)');
        foreach ($selectedOptions as $optionId) {
            $stmt->execute([$guessId, $qid, $optionId]);
        }
    }

    if ($answeredCount === 0) {
        throw new RuntimeException('Please answer at least one question.');
    }

    $pdo->commit();
    return $guessId;
}

$boardId = (int)($_GET['board_id'] ?? 0);
$questionId = (int)($_GET['question_id'] ?? 0);
$editBoardId = (int)($_GET['edit_board_id'] ?? 0);
$editQuestionId = (int)($_GET['edit_question_id'] ?? 0);
$editOptionId = (int)($_GET['edit_option_id'] ?? 0);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    try {
        switch ($action) {
            case 'create_board':
                $name = trim($_POST['name'] ?? '');
                $status = (int)($_POST['status'] ?? 1);
                $stmt = $pdo->prepare('INSERT INTO board (name, status) VALUES (?, ?)');
                $stmt->execute([$name, $status]);
                flash('Board created.');
                $boardId = (int)$pdo->lastInsertId();
                break;
            case 'update_board':
                $id = (int)($_POST['id'] ?? 0);
                $name = trim($_POST['name'] ?? '');
                $status = (int)($_POST['status'] ?? 1);
                $stmt = $pdo->prepare('UPDATE board SET name = ?, status = ? WHERE id = ?');
                $stmt->execute([$name, $status, $id]);
                flash('Board updated.');
                $boardId = $id;
                break;
            case 'delete_board':
                $id = (int)($_POST['id'] ?? 0);
                $stmt = $pdo->prepare('DELETE FROM board WHERE id = ?');
                $stmt->execute([$id]);
                flash('Board deleted.');
                if ($boardId === $id) {
                    $boardId = 0;
                }
                break;
            case 'create_question':
                $boardId = (int)($_POST['board_id'] ?? 0);
                $context = trim($_POST['context'] ?? '');
                $choiceNumber = (int)($_POST['choice_number'] ?? 1);
                $factor = (float)($_POST['factor'] ?? 1);
                $status = (int)($_POST['status'] ?? 1);
                $stmt = $pdo->prepare('INSERT INTO questions (board_id, context, choice_number, factor, status) VALUES (?, ?, ?, ?, ?)');
                $stmt->execute([$boardId, $context, $choiceNumber, $factor, $status]);
                flash('Question created.');
                $questionId = (int)$pdo->lastInsertId();
                break;
            case 'update_question':
                $id = (int)($_POST['id'] ?? 0);
                $boardId = (int)($_POST['board_id'] ?? 0);
                $context = trim($_POST['context'] ?? '');
                $choiceNumber = (int)($_POST['choice_number'] ?? 1);
                $factor = (float)($_POST['factor'] ?? 1);
                $status = (int)($_POST['status'] ?? 1);
                $stmt = $pdo->prepare('UPDATE questions SET board_id = ?, context = ?, choice_number = ?, factor = ?, status = ? WHERE id = ?');
                $stmt->execute([$boardId, $context, $choiceNumber, $factor, $status, $id]);
                flash('Question updated.');
                $questionId = $id;
                break;
            case 'delete_question':
                $id = (int)($_POST['id'] ?? 0);
                $stmt = $pdo->prepare('DELETE FROM questions WHERE id = ?');
                $stmt->execute([$id]);
                flash('Question deleted.');
                if ($questionId === $id) {
                    $questionId = 0;
                }
                break;
            case 'create_option':
                $questionId = (int)($_POST['question_id'] ?? 0);
                $item = trim($_POST['item'] ?? '');
                $status = (int)($_POST['status'] ?? 1);
                $stmt = $pdo->prepare('INSERT INTO options (question_id, item, status) VALUES (?, ?, ?)');
                $stmt->execute([$questionId, $item, $status]);
                flash('Option created.');
                break;
            case 'update_option':
                $id = (int)($_POST['id'] ?? 0);
                $questionId = (int)($_POST['question_id'] ?? 0);
                $item = trim($_POST['item'] ?? '');
                $status = (int)($_POST['status'] ?? 1);
                $stmt = $pdo->prepare('UPDATE options SET question_id = ?, item = ?, status = ? WHERE id = ?');
                $stmt->execute([$questionId, $item, $status, $id]);
                flash('Option updated.');
                break;
            case 'delete_option':
                $id = (int)($_POST['id'] ?? 0);
                $stmt = $pdo->prepare('DELETE FROM options WHERE id = ?');
                $stmt->execute([$id]);
                flash('Option deleted.');
                break;
            case 'toggle_correct_option':
                $optionId = (int)($_POST['option_id'] ?? 0);
                $stmt = $pdo->prepare('SELECT is_it_correct_ans FROM options WHERE id = ?');
                $stmt->execute([$optionId]);
                $current = (int)($stmt->fetchColumn() ?? 0);
                $newValue = $current === 1 ? 0 : 1;
                $pdo->prepare('UPDATE options SET is_it_correct_ans = ? WHERE id = ?')->execute([$newValue, $optionId]);
                flash('Correct answer updated.');
                break;
            case 'post_guess':
                $targetMobile = trim($_POST['target_mobile'] ?? '');
                if (!preg_match('/^\d{11}$/', $targetMobile)) {
                    throw new RuntimeException('Enter a valid 11-digit mobile number.');
                }
                $optionsByQuestion = $_POST['options'] ?? [];
                $amountsByQuestion = $_POST['amount'] ?? [];

                $anyAnswered = false;
                foreach ($optionsByQuestion as $qid => $opts) {
                    if (!empty($opts)) {
                        $anyAnswered = true;
                        break;
                    }
                }
                $anyAmount = false;
                foreach ($amountsByQuestion as $amount) {
                    if ((float)$amount > 0) {
                        $anyAmount = true;
                        break;
                    }
                }
                if (!$anyAnswered && !$anyAmount) {
                    throw new RuntimeException('Please answer at least one question and enter an amount.');
                }

                $totalAmount = 0.0;
                foreach ($amountsByQuestion as $amountRaw) {
                    $totalAmount += (float)$amountRaw;
                }

                $stmt = $pdo->prepare('SELECT id FROM users WHERE mobile = ? LIMIT 1');
                $stmt->execute([$targetMobile]);
                $userId = (int)($stmt->fetchColumn() ?? 0);

                if ($userId <= 0) {
                    $_SESSION['pending_post_guess'] = [
                        'mobile' => $targetMobile,
                        'options' => $optionsByQuestion,
                        'amounts' => $amountsByQuestion,
                        'total' => $totalAmount,
                        'mode' => 'new_user',
                    ];
                    $_SESSION['post_guess_modal'] = [
                        'title' => 'New User',
                        'message' => 'This is a new user. Do you want to register?',
                        'label' => 'Initial balance',
                        'min' => $totalAmount,
                        'default' => $totalAmount,
                    ];
                    break;
                }

                $stmt = $pdo->prepare('SELECT COALESCE(SUM(amount),0) FROM recharge WHERE user_id = ? AND status = 1');
                $stmt->execute([$userId]);
                $balance = (float)$stmt->fetchColumn();
                $stmt = $pdo->prepare('SELECT COALESCE(SUM(amount),0) FROM guess_val WHERE user_id = ?');
                $stmt->execute([$userId]);
                $spent = (float)$stmt->fetchColumn();
                $available = $balance - $spent;

                if ($totalAmount > $available) {
                    $needed = $totalAmount - $available;
                    $_SESSION['pending_post_guess'] = [
                        'mobile' => $targetMobile,
                        'user_id' => $userId,
                        'options' => $optionsByQuestion,
                        'amounts' => $amountsByQuestion,
                        'total' => $totalAmount,
                        'mode' => 'recharge',
                        'needed' => $needed,
                    ];
                    $_SESSION['post_guess_modal'] = [
                        'title' => 'Insufficient Balance',
                        'message' => 'Amount is insufficient. You need to recharge at least ' . number_format($needed, 2) . '.',
                        'label' => 'Recharge amount',
                        'min' => $needed,
                        'default' => $needed,
                    ];
                    break;
                }

                foreach ($amountsByQuestion as $qid => $amountRaw) {
                    $qid = (int)$qid;
                    $amount = (float)$amountRaw;
                    $selected = $optionsByQuestion[$qid] ?? [];
                    if ($amount > 0 && empty($selected)) {
                        throw new RuntimeException('Please select options for every question with an amount.');
                    }
                }

                $guessId = save_guess($pdo, $userId, $optionsByQuestion, $amountsByQuestion);
                flash("Guess saved successfully. Guess ID: {$guessId}.");
                set_flash_popup("Your guess id is {$guessId}. Your guess is saved successfully.");
                break;
            case 'confirm_post_guess':
                $data = $_SESSION['pending_post_guess'] ?? null;
                if (!$data) {
                    throw new RuntimeException('No pending guess found.');
                }
                $amount = (float)($_POST['balance_amount'] ?? 0);
                $minAmount = (float)($data['mode'] === 'recharge' ? ($data['needed'] ?? 0) : ($data['total'] ?? 0));
                if ($amount < $minAmount) {
                    throw new RuntimeException('Amount is below the required minimum.');
                }

                $pdo->beginTransaction();
                if ($data['mode'] === 'new_user') {
                    $stmt = $pdo->prepare('INSERT INTO users (mobile, role, status) VALUES (?, 3, 1)');
                    $stmt->execute([$data['mobile']]);
                    $userId = (int)$pdo->lastInsertId();
                } else {
                    $userId = (int)($data['user_id'] ?? 0);
                }
                if ($userId <= 0) {
                    throw new RuntimeException('User not found.');
                }
                $stmt = $pdo->prepare('INSERT INTO recharge (user_id, amount, tnx_num, status) VALUES (?, ?, ?, 1)');
                $stmt->execute([$userId, $amount, 'ADMIN']);

                $pdo->commit();

                $guessId = save_guess($pdo, $userId, $data['options'] ?? [], $data['amounts'] ?? []);
                unset($_SESSION['pending_post_guess']);
                flash("Guess saved successfully. Guess ID: {$guessId}.");
                set_flash_popup("Your guess id is {$guessId}. Your guess is saved successfully.");
                break;
            case 'upload_csv':
                if (empty($_FILES['csv_file']['tmp_name'])) {
                    throw new RuntimeException('CSV file is required.');
                }
                $handle = fopen($_FILES['csv_file']['tmp_name'], 'r');
                if ($handle === false) {
                    throw new RuntimeException('Failed to open CSV.');
                }

                $imported = 0;
                $pdo->beginTransaction();
                while (($row = fgetcsv($handle)) !== false) {
                    if (!$row || count($row) < 5) {
                        continue;
                    }
                    $boardName = trim((string)$row[0]);
                    $questionText = trim((string)$row[1]);
                    $choiceNumber = (int)trim((string)$row[2]);
                    $factor = (float)trim((string)$row[3]);
                    $optionsRaw = array_slice($row, 4);

                    if ($boardName === '' || $questionText === '') {
                        continue;
                    }

                    $stmt = $pdo->prepare('SELECT id FROM board WHERE name = ? LIMIT 1');
                    $stmt->execute([$boardName]);
                    $board = $stmt->fetch();
                    if ($board) {
                        $boardId = (int)$board['id'];
                    } else {
                        $stmt = $pdo->prepare('INSERT INTO board (name, status) VALUES (?, 1)');
                        $stmt->execute([$boardName]);
                        $boardId = (int)$pdo->lastInsertId();
                    }

                    $stmt = $pdo->prepare('INSERT INTO questions (board_id, context, choice_number, factor, status) VALUES (?, ?, ?, ?, 1)');
                    $stmt->execute([$boardId, $questionText, max($choiceNumber, 1), $factor ?: 1]);
                    $questionId = (int)$pdo->lastInsertId();

                    $correctCount = 0;
                    foreach ($optionsRaw as $optionRaw) {
                        $optionRaw = trim((string)$optionRaw);
                        if ($optionRaw === '') {
                            continue;
                        }
                        $isCorrect = false;
                        if (str_starts_with($optionRaw, '*')) {
                            $isCorrect = true;
                            $correctCount++;
                            $optionRaw = ltrim($optionRaw, '* ');
                        }
                        $stmt = $pdo->prepare('INSERT INTO options (question_id, item, is_it_correct_ans, status) VALUES (?, ?, ?, 1)');
                        $stmt->execute([$questionId, $optionRaw, $isCorrect ? 1 : 0]);
                    }
                    if ($correctCount > 0 && $correctCount !== max($choiceNumber, 1)) {
                        throw new RuntimeException("Correct options count ({$correctCount}) must equal choice_number (" . max($choiceNumber, 1) . ") for question: {$questionText}");
                    }
                    $imported++;
                }
                fclose($handle);
                $pdo->commit();
                flash("CSV imported. Rows processed: {$imported}.");
                break;
        }
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        flash('Action failed: ' . $e->getMessage(), 'danger');
    }

    $redirect = BASE_PATH . '/superadmin/index.php';
    $query = [];
    if ($boardId) {
        $query['board_id'] = $boardId;
    }
    if ($questionId) {
        $query['question_id'] = $questionId;
    }
    if ($query) {
        $redirect .= '?' . http_build_query($query);
    }
    header('Location: ' . $redirect);
    exit;
}

$flash = take_flash();
$flashPopup = take_flash_popup();
$boards = $pdo->query('SELECT * FROM board ORDER BY id DESC')->fetchAll();
$allQuestions = $pdo->query('SELECT * FROM questions ORDER BY id DESC')->fetchAll();
$questionsByBoardAll = [];
foreach ($allQuestions as $question) {
    $questionsByBoardAll[$question['board_id']][] = $question;
}

if (!$boardId && $questionId) {
    $stmt = $pdo->prepare('SELECT board_id FROM questions WHERE id = ?');
    $stmt->execute([$questionId]);
    $row = $stmt->fetch();
    if ($row) {
        $boardId = (int)$row['board_id'];
    }
}
$selectedBoard = null;
if ($boardId) {
    $stmt = $pdo->prepare('SELECT * FROM board WHERE id = ?');
    $stmt->execute([$boardId]);
    $selectedBoard = $stmt->fetch();
}
$questions = [];
$selectedQuestion = null;
if ($boardId) {
    $stmt = $pdo->prepare('SELECT * FROM questions WHERE board_id = ? ORDER BY id DESC');
    $stmt->execute([$boardId]);
    $questions = $stmt->fetchAll();
}
if ($questionId) {
    $stmt = $pdo->prepare('SELECT * FROM questions WHERE id = ?');
    $stmt->execute([$questionId]);
    $selectedQuestion = $stmt->fetch();
}
$options = [];
if ($questionId) {
    $stmt = $pdo->prepare('SELECT * FROM options WHERE question_id = ? ORDER BY id ASC');
    $stmt->execute([$questionId]);
    $options = $stmt->fetchAll();
}

$activeBoards = $pdo->query('SELECT * FROM board WHERE status = 1 ORDER BY id ASC')->fetchAll();
$activeQuestionsByBoard = [];
$activeOptionsByQuestion = [];
if ($activeBoards) {
    $activeBoardIds = array_column($activeBoards, 'id');
    $inBoards = implode(',', array_fill(0, count($activeBoardIds), '?'));
    $stmt = $pdo->prepare("SELECT * FROM questions WHERE status = 1 AND board_id IN ($inBoards) ORDER BY id ASC");
    $stmt->execute($activeBoardIds);
    $activeQuestions = $stmt->fetchAll();
    foreach ($activeQuestions as $question) {
        $activeQuestionsByBoard[$question['board_id']][] = $question;
    }
    if ($activeQuestions) {
        $activeQuestionIds = array_column($activeQuestions, 'id');
        $inQuestions = implode(',', array_fill(0, count($activeQuestionIds), '?'));
        $stmt = $pdo->prepare("SELECT * FROM options WHERE status = 1 AND question_id IN ($inQuestions) ORDER BY id ASC");
        $stmt->execute($activeQuestionIds);
        $activeOptions = $stmt->fetchAll();
        foreach ($activeOptions as $option) {
            $activeOptionsByQuestion[$option['question_id']][] = $option;
        }
    }
}

$editBoard = null;
if ($editBoardId) {
    $stmt = $pdo->prepare('SELECT * FROM board WHERE id = ?');
    $stmt->execute([$editBoardId]);
    $editBoard = $stmt->fetch();
}
$editQuestion = null;
if ($editQuestionId) {
    $stmt = $pdo->prepare('SELECT * FROM questions WHERE id = ?');
    $stmt->execute([$editQuestionId]);
    $editQuestion = $stmt->fetch();
}
$editOption = null;
if ($editOptionId) {
    $stmt = $pdo->prepare('SELECT * FROM options WHERE id = ?');
    $stmt->execute([$editOptionId]);
    $editOption = $stmt->fetch();
}
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Superadmin Control</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Manrope:wght@400;600;700&display=swap" rel="stylesheet">
    <style>
        body {
            font-family: "Manrope", sans-serif;
            background: linear-gradient(120deg, #eef2ff 0%, #fdf4ff 50%, #fef3c7 100%);
        }
        .glass {
            background: rgba(255, 255, 255, 0.86);
            backdrop-filter: blur(12px);
            border: 1px solid rgba(148, 163, 184, 0.3);
        }
        .section-title {
            font-size: 0.85rem;
            letter-spacing: 0.08em;
            text-transform: uppercase;
            color: #64748b;
        }
        .badge-soft {
            background: rgba(59, 130, 246, 0.1);
            color: #1d4ed8;
        }
    </style>
</head>
<body>
    <nav class="navbar navbar-expand-lg bg-white border-bottom">
        <div class="container-fluid">
            <span class="navbar-brand fw-bold">Fare Game Superadmin</span>
            <div class="ms-auto d-flex gap-2">
                <button class="btn btn-outline-primary btn-sm" data-bs-toggle="modal" data-bs-target="#csvUploadModal">Upload CSV</button>
                <a class="btn btn-outline-dark btn-sm" href="<?= htmlspecialchars(BASE_PATH, ENT_QUOTES, 'UTF-8') ?>/superadmin/guesses.php">Guesses</a>
                <a class="btn btn-outline-info btn-sm" href="<?= htmlspecialchars(BASE_PATH, ENT_QUOTES, 'UTF-8') ?>/superadmin/users.php">Users</a>
                <a class="btn btn-outline-warning btn-sm" href="<?= htmlspecialchars(BASE_PATH, ENT_QUOTES, 'UTF-8') ?>/superadmin/trans.php">Trans</a>
                <a class="btn btn-outline-secondary btn-sm" href="<?= htmlspecialchars(BASE_PATH, ENT_QUOTES, 'UTF-8') ?>/profile.php">Profile</a>
                <a class="btn btn-outline-secondary btn-sm" href="<?= htmlspecialchars(BASE_PATH, ENT_QUOTES, 'UTF-8') ?>/superadmin/settings.php">Settings</a>
                <a class="btn btn-outline-secondary btn-sm" href="<?= htmlspecialchars(BASE_PATH, ENT_QUOTES, 'UTF-8') ?>/superadmin/question_paper.php">Question Paper</a>
                <a class="btn btn-outline-danger btn-sm" href="<?= htmlspecialchars(BASE_PATH, ENT_QUOTES, 'UTF-8') ?>/superadmin/logout.php">Logout</a>
            </div>
        </div>
    </nav>

    <div class="container py-4">
        <?php if ($flash): ?>
            <div class="alert alert-<?= htmlspecialchars($flash['type'], ENT_QUOTES, 'UTF-8') ?>">
                <?= htmlspecialchars($flash['message'], ENT_QUOTES, 'UTF-8') ?>
            </div>
        <?php endif; ?>
        <?php if ($flashPopup): ?>
            <div class="modal fade" id="guessSavedModal" tabindex="-1" aria-hidden="true">
                <div class="modal-dialog modal-dialog-centered">
                    <div class="modal-content">
                        <div class="modal-header">
                            <h5 class="modal-title">Guess Saved</h5>
                            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                        </div>
                        <div class="modal-body">
                            <?= htmlspecialchars($flashPopup, ENT_QUOTES, 'UTF-8') ?>
                        </div>
                        <div class="modal-footer">
                            <button type="button" class="btn btn-primary" data-bs-dismiss="modal">OK</button>
                        </div>
                    </div>
                </div>
            </div>
        <?php endif; ?>

        <div class="row g-4">
            <div class="col-lg-4">
                <div class="glass rounded-4 p-4 h-100" id="options-section">
                    <div class="section-title mb-3">Boards</div>
                    <form method="post" class="mb-4">
                        <?php if ($editBoard): ?>
                            <input type="hidden" name="action" value="update_board">
                            <input type="hidden" name="id" value="<?= (int)$editBoard['id'] ?>">
                        <?php else: ?>
                            <input type="hidden" name="action" value="create_board">
                        <?php endif; ?>
                        <div class="mb-2">
                            <input type="text" name="name" class="form-control" placeholder="Board name" required value="<?= htmlspecialchars($editBoard['name'] ?? '', ENT_QUOTES, 'UTF-8') ?>">
                        </div>
                        <div class="mb-3">
                            <select name="status" class="form-select">
                                <option value="1" <?= (($editBoard['status'] ?? 1) == 1) ? 'selected' : '' ?>>Active</option>
                                <option value="0" <?= (($editBoard['status'] ?? 1) == 0) ? 'selected' : '' ?>>Inactive</option>
                            </select>
                        </div>
                        <button class="btn btn-primary w-100" type="submit">
                            <?= $editBoard ? 'Update Board' : 'Create Board' ?>
                        </button>
                    </form>

                    <div class="list-group">
                        <?php foreach ($boards as $board): ?>
                            <div class="list-group-item d-flex justify-content-between align-items-center">
                                <div>
                                    <a class="fw-semibold text-decoration-none" href="<?= htmlspecialchars(BASE_PATH, ENT_QUOTES, 'UTF-8') ?>/superadmin/index.php?board_id=<?= (int)$board['id'] ?>">
                                        <?= htmlspecialchars($board['name'], ENT_QUOTES, 'UTF-8') ?>
                                    </a>
                                    <div class="small text-muted">#<?= (int)$board['id'] ?></div>
                                </div>
                                <div class="d-flex gap-2">
                                    <a class="btn btn-sm btn-outline-secondary" href="<?= htmlspecialchars(BASE_PATH, ENT_QUOTES, 'UTF-8') ?>/superadmin/index.php?board_id=<?= (int)$board['id'] ?>&edit_board_id=<?= (int)$board['id'] ?>">Edit</a>
                                    <form method="post" onsubmit="return confirm('Delete this board?')">
                                        <input type="hidden" name="action" value="delete_board">
                                        <input type="hidden" name="id" value="<?= (int)$board['id'] ?>">
                                        <button class="btn btn-sm btn-outline-danger" type="submit">Delete</button>
                                    </form>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>

            <div class="col-lg-4">
                <div class="glass rounded-4 p-4 h-100">
                    <div class="section-title mb-3">Questions</div>
                    <?php if (!$boardId): ?>
                        <p class="text-muted">Select a board to manage questions.</p>
                    <?php else: ?>
                        <form method="post" class="mb-4">
                            <?php if ($editQuestion): ?>
                                <input type="hidden" name="action" value="update_question">
                                <input type="hidden" name="id" value="<?= (int)$editQuestion['id'] ?>">
                            <?php else: ?>
                                <input type="hidden" name="action" value="create_question">
                            <?php endif; ?>
                            <div class="mb-2">
                                <label class="form-label small text-muted">Board</label>
                                <select name="board_id" class="form-select" required>
                                    <?php
                                    $selectedBoardId = $editQuestion['board_id'] ?? $boardId;
                                    foreach ($boards as $board):
                                    ?>
                                        <option value="<?= (int)$board['id'] ?>" <?= ((int)$selectedBoardId === (int)$board['id']) ? 'selected' : '' ?>>
                                            <?= htmlspecialchars($board['name'], ENT_QUOTES, 'UTF-8') ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="mb-2">
                                <textarea name="context" class="form-control" placeholder="Question text" rows="2" required><?= htmlspecialchars($editQuestion['context'] ?? '', ENT_QUOTES, 'UTF-8') ?></textarea>
                            </div>
                            <div class="row g-2 mb-2">
                                <div class="col-6">
                                    <label class="form-label small text-muted">Choice number</label>
                                    <input type="number" name="choice_number" class="form-control" min="1" value="<?= htmlspecialchars((string)($editQuestion['choice_number'] ?? 1), ENT_QUOTES, 'UTF-8') ?>">
                                </div>
                                <div class="col-6">
                                    <label class="form-label small text-muted">Factor</label>
                                    <input type="number" name="factor" class="form-control" step="0.01" value="<?= htmlspecialchars((string)($editQuestion['factor'] ?? 1), ENT_QUOTES, 'UTF-8') ?>">
                                </div>
                            </div>
                            <div class="mb-3">
                                <select name="status" class="form-select">
                                    <option value="1" <?= (($editQuestion['status'] ?? 1) == 1) ? 'selected' : '' ?>>Active</option>
                                    <option value="0" <?= (($editQuestion['status'] ?? 1) == 0) ? 'selected' : '' ?>>Inactive</option>
                                </select>
                            </div>
                            <button class="btn btn-primary w-100" type="submit">
                                <?= $editQuestion ? 'Update Question' : 'Create Question' ?>
                            </button>
                        </form>

                        <div class="list-group">
                            <?php foreach ($questions as $question): ?>
                                <div class="list-group-item">
                                    <div class="d-flex justify-content-between align-items-start">
                                        <div>
                                            <a class="fw-semibold text-decoration-none" href="<?= htmlspecialchars(BASE_PATH, ENT_QUOTES, 'UTF-8') ?>/superadmin/index.php?board_id=<?= (int)$boardId ?>&question_id=<?= (int)$question['id'] ?>">
                                                <?= htmlspecialchars($question['context'], ENT_QUOTES, 'UTF-8') ?>
                                            </a>
                                            <div class="small text-muted">Choices: <?= (int)$question['choice_number'] ?> · Factor: <?= htmlspecialchars((string)$question['factor'], ENT_QUOTES, 'UTF-8') ?></div>
                                        </div>
                                        <span class="badge badge-soft"><?= ($question['status'] == 1) ? 'Active' : 'Inactive' ?></span>
                                    </div>
                                    <div class="d-flex gap-2 mt-2">
                                        <a class="btn btn-sm btn-outline-secondary" href="<?= htmlspecialchars(BASE_PATH, ENT_QUOTES, 'UTF-8') ?>/superadmin/index.php?board_id=<?= (int)$boardId ?>&edit_question_id=<?= (int)$question['id'] ?>">Edit</a>
                                        <form method="post" onsubmit="return confirm('Delete this question?')">
                                            <input type="hidden" name="action" value="delete_question">
                                            <input type="hidden" name="id" value="<?= (int)$question['id'] ?>">
                                            <button class="btn btn-sm btn-outline-danger" type="submit">Delete</button>
                                        </form>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>
            </div>

            <div class="col-lg-4">
                <div class="glass rounded-4 p-4 h-100">
                    <div class="section-title mb-3">Options</div>
                    <?php if (!$boards): ?>
                        <p class="text-muted">Create a board to manage options.</p>
                    <?php else: ?>
                        <form method="get" action="<?= htmlspecialchars(BASE_PATH, ENT_QUOTES, 'UTF-8') ?>/superadmin/index.php#options-section" class="mb-3">
                            <label class="form-label small text-muted">Board</label>
                            <select name="board_id" class="form-select mb-2" onchange="this.form.submit()">
                                <option value="">Select a board</option>
                                <?php foreach ($boards as $board): ?>
                                    <option value="<?= (int)$board['id'] ?>" <?= ($boardId === (int)$board['id']) ? 'selected' : '' ?>>
                                        <?= htmlspecialchars($board['name'], ENT_QUOTES, 'UTF-8') ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <label class="form-label small text-muted">Question</label>
                            <select name="question_id" class="form-select" onchange="this.form.submit()">
                                <option value="">Select a question</option>
                                <?php foreach (($questionsByBoardAll[$boardId] ?? []) as $question): ?>
                                    <option value="<?= (int)$question['id'] ?>" <?= ($questionId === (int)$question['id']) ? 'selected' : '' ?>>
                                        <?= htmlspecialchars($question['context'], ENT_QUOTES, 'UTF-8') ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </form>

                        <?php if (!$questionId): ?>
                            <p class="text-muted">Select a question to manage options.</p>
                        <?php else: ?>
                        <form method="post" class="mb-4">
                            <?php if ($editOption): ?>
                                <input type="hidden" name="action" value="update_option">
                                <input type="hidden" name="id" value="<?= (int)$editOption['id'] ?>">
                            <?php else: ?>
                                <input type="hidden" name="action" value="create_option">
                            <?php endif; ?>
                            <input type="hidden" name="question_id" value="<?= (int)$questionId ?>">
                            <div class="mb-2">
                                <input type="text" name="item" class="form-control" placeholder="Option text" required value="<?= htmlspecialchars($editOption['item'] ?? '', ENT_QUOTES, 'UTF-8') ?>">
                            </div>
                            <div class="mb-3">
                                <select name="status" class="form-select">
                                    <option value="1" <?= (($editOption['status'] ?? 1) == 1) ? 'selected' : '' ?>>Active</option>
                                    <option value="0" <?= (($editOption['status'] ?? 1) == 0) ? 'selected' : '' ?>>Inactive</option>
                                </select>
                            </div>
                            <button class="btn btn-primary w-100" type="submit">
                                <?= $editOption ? 'Update Option' : 'Create Option' ?>
                            </button>
                        </form>

                        <div class="list-group">
                            <?php foreach ($options as $option): ?>
                                <div class="list-group-item">
                                    <div class="d-flex justify-content-between align-items-center">
                                        <div>
                                            <?= htmlspecialchars($option['item'], ENT_QUOTES, 'UTF-8') ?>
                                            <?php if ((int)$option['is_it_correct_ans'] === 1): ?>
                                                <span class="badge text-bg-success ms-2">Correct</span>
                                            <?php endif; ?>
                                        </div>
                                        <span class="badge badge-soft"><?= ($option['status'] == 1) ? 'Active' : 'Inactive' ?></span>
                                    </div>
                                    <div class="d-flex gap-2 mt-2">
                                        <form method="post">
                                            <input type="hidden" name="action" value="toggle_correct_option">
                                            <input type="hidden" name="option_id" value="<?= (int)$option['id'] ?>">
                                            <button class="btn btn-sm btn-outline-success" type="submit">Toggle Correct</button>
                                        </form>
                                        <a class="btn btn-sm btn-outline-secondary" href="<?= htmlspecialchars(BASE_PATH, ENT_QUOTES, 'UTF-8') ?>/superadmin/index.php?board_id=<?= (int)$boardId ?>&question_id=<?= (int)$questionId ?>&edit_option_id=<?= (int)$option['id'] ?>">Edit</a>
                                        <form method="post" onsubmit="return confirm('Delete this option?')">
                                            <input type="hidden" name="action" value="delete_option">
                                            <input type="hidden" name="id" value="<?= (int)$option['id'] ?>">
                                            <button class="btn btn-sm btn-outline-danger" type="submit">Delete</button>
                                        </form>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                        <?php endif; ?>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>

    <div class="modal fade" id="csvUploadModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <form method="post" enctype="multipart/form-data">
                    <input type="hidden" name="action" value="upload_csv">
                    <div class="modal-header">
                        <h5 class="modal-title">Upload CSV</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body">
                        <p class="text-muted small mb-3">
                            CSV format: board, question, choice_number, factor, option_1, option_2, ...
                            Mark correct options by prefixing <strong>*</strong>. If you use <strong>*</strong>,
                            the total number of <strong>*</strong> must match <em>choice_number</em>.
                        </p>
                        <input type="file" name="csv_file" accept=".csv,text/csv" class="form-control" required>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-primary">Import</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <div class="modal fade" id="postGuessModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-xl modal-dialog-scrollable">
            <div class="modal-content">
                <form method="post">
                    <input type="hidden" name="action" value="post_guess">
                    <div class="modal-header">
                        <h5 class="modal-title">Post Guess</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body">
                        <?php if (!$activeBoards): ?>
                            <div class="alert alert-info">No active boards to post.</div>
                        <?php endif; ?>
                        <div class="mb-4">
                            <label class="form-label">Mobile Number (11 digits)</label>
                            <input type="text" name="target_mobile" class="form-control" required minlength="11" maxlength="11" pattern="\d{11}" inputmode="numeric">
                        </div>
                        <?php foreach ($activeBoards as $board): ?>
                            <div class="mb-4">
                                <div class="fw-bold text-center mb-3"><?= htmlspecialchars($board['name'], ENT_QUOTES, 'UTF-8') ?></div>
                                <?php $boardQuestions = $activeQuestionsByBoard[$board['id']] ?? []; ?>
                                <?php if (!$boardQuestions): ?>
                                    <div class="text-muted">No active questions.</div>
                                <?php endif; ?>
                                <?php foreach ($boardQuestions as $questionIndex => $question): ?>
                                    <div class="border rounded-3 p-3 mb-3 question-block" data-question-id="<?= (int)$question['id'] ?>" data-choice-number="<?= (int)$question['choice_number'] ?>">
                                        <div class="fw-semibold mb-2">
                                            Q<?= $questionIndex + 1 ?>. <?= htmlspecialchars($question['context'], ENT_QUOTES, 'UTF-8') ?>
                                            <span class="text-muted small">(Choose <?= (int)$question['choice_number'] ?>)</span>
                                            <span class="text-muted small">(Factor- <?= htmlspecialchars((string)$question['factor'], ENT_QUOTES, 'UTF-8') ?>)</span>
                                        </div>
                                        <div class="row g-2 mb-3">
                                            <?php foreach (($activeOptionsByQuestion[$question['id']] ?? []) as $option): ?>
                                                <div class="col-md-6 col-lg-3">
                                                    <div class="form-check">
                                                        <input class="form-check-input" type="checkbox" name="options[<?= (int)$question['id'] ?>][]" value="<?= (int)$option['id'] ?>" id="opt-<?= (int)$option['id'] ?>">
                                                        <label class="form-check-label" for="opt-<?= (int)$option['id'] ?>">
                                                            <?= htmlspecialchars($option['item'], ENT_QUOTES, 'UTF-8') ?>
                                                        </label>
                                                    </div>
                                                </div>
                                            <?php endforeach; ?>
                                        </div>
                                        <div class="d-flex flex-wrap align-items-center gap-2 small text-muted">
                                            <label class="form-label mb-0">Amount</label>
                                            <input type="number" step="0.01" min="0" class="form-control form-control-sm question-amount" name="amount[<?= (int)$question['id'] ?>]" data-factor="<?= htmlspecialchars((string)$question['factor'], ENT_QUOTES, 'UTF-8') ?>" value="0" style="max-width: 70px;">
                                            <span>After factor -</span>
                                            <span class="factored-value">0</span>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        <?php endforeach; ?>
                    </div>
                    <div class="modal-footer d-flex flex-column align-items-stretch">
                        <div id="postGuessWarning" class="alert alert-danger d-none mb-2"></div>
                        <div class="d-flex justify-content-between w-100 mb-2">
                            <div class="fw-semibold">Total Amount: <span id="totalAmount">0</span></div>
                            <div class="fw-semibold">Total Factored Amount: <span id="totalFactored">0</span></div>
                        </div>
                        <div class="d-flex gap-2">
                            <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                            <button type="submit" class="btn btn-success">Post / Save</button>
                        </div>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <?php $postGuessModal = take_post_guess_modal(); ?>
    <?php if ($postGuessModal): ?>
        <div class="modal fade" id="postGuessBalanceModal" tabindex="-1" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered">
                <div class="modal-content glass">
                    <form method="post">
                        <input type="hidden" name="action" value="confirm_post_guess">
                        <div class="modal-header">
                            <h5 class="modal-title"><?= htmlspecialchars($postGuessModal['title'], ENT_QUOTES, 'UTF-8') ?></h5>
                            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                        </div>
                        <div class="modal-body">
                            <p class="text-muted"><?= htmlspecialchars($postGuessModal['message'], ENT_QUOTES, 'UTF-8') ?></p>
                            <div class="mb-3">
                                <label class="form-label"><?= htmlspecialchars($postGuessModal['label'], ENT_QUOTES, 'UTF-8') ?></label>
                                <input type="number" step="0.01" min="<?= htmlspecialchars((string)$postGuessModal['min'], ENT_QUOTES, 'UTF-8') ?>" name="balance_amount" class="form-control" value="<?= htmlspecialchars((string)$postGuessModal['default'], ENT_QUOTES, 'UTF-8') ?>" required>
                            </div>
                        </div>
                        <div class="modal-footer">
                            <button type="submit" class="btn btn-primary">OK</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    <?php endif; ?>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
    <style>
        #postGuessModal .modal-dialog {
            max-width: 90vw;
        }
        @media (min-width: 768px) {
            #postGuessModal .modal-dialog {
                max-width: 65vw;
            }
        }
        @media (min-width: 992px) {
            #postGuessModal .modal-dialog {
                max-width: 35vw;
            }
        }
        #postGuessModal .modal-body {
            max-height: 70vh;
            overflow-y: auto;
        }
    </style>
    <script>
        const amountInputs = document.querySelectorAll('.question-amount');
        const totalAmountEl = document.getElementById('totalAmount');
        const totalFactoredEl = document.getElementById('totalFactored');

        function toNumber(value) {
            const num = parseFloat(value);
            return Number.isFinite(num) ? num : 0;
        }

        function updateTotals() {
            let totalAmount = 0;
            let totalFactored = 0;
            amountInputs.forEach((input) => {
                const amount = toNumber(input.value);
                const factor = toNumber(input.dataset.factor);
                const factored = amount * factor;
                totalAmount += amount;
                totalFactored += factored;

                const block = input.closest('.question-block');
                if (block) {
                const factoredEl = block.querySelector('.factored-value');
                if (factoredEl) factoredEl.textContent = factored.toFixed(2);
                }
            });
            totalAmountEl.textContent = totalAmount.toFixed(2);
            totalFactoredEl.textContent = totalFactored.toFixed(2);
        }

        amountInputs.forEach((input) => {
            input.addEventListener('input', updateTotals);
        });

        document.querySelectorAll('.question-block').forEach((block) => {
            const maxChoice = parseInt(block.dataset.choiceNumber || '0', 10);
            const checkboxes = block.querySelectorAll('.form-check-input');
            checkboxes.forEach((checkbox) => {
                checkbox.addEventListener('change', () => {
                    if (!maxChoice) return;
                    const checked = block.querySelectorAll('.form-check-input:checked');
                    if (checked.length > maxChoice) {
                        checkbox.checked = false;
                    }
                });
            });
        });

        const postGuessForm = document.querySelector('#postGuessModal form');
        const warningBox = document.getElementById('postGuessWarning');
        postGuessForm.addEventListener('submit', (event) => {
            let hasError = false;
            let message = '';
            let anyAnswered = false;
            let anyAmount = false;
            document.querySelectorAll('.question-block').forEach((block) => {
                block.classList.remove('border-danger');
                const checked = block.querySelectorAll('.form-check-input:checked');
                const maxChoice = parseInt(block.dataset.choiceNumber || '0', 10);
                const amountInput = block.querySelector('.question-amount');
                const amount = amountInput ? toNumber(amountInput.value) : 0;
                if (checked.length > 0) {
                    anyAnswered = true;
                }
                if (amount > 0) {
                    anyAmount = true;
                }
                if (checked.length > 0 && amount <= 0) {
                    hasError = true;
                    block.classList.add('border-danger');
                    message = 'Please enter an amount for every answered question.';
                }
                if (amount > 0 && checked.length === 0) {
                    hasError = true;
                    block.classList.add('border-danger');
                    message = 'Please select options for every question with an amount.';
                }
                if (maxChoice > 0 && checked.length > 0 && checked.length < maxChoice) {
                    hasError = true;
                    block.classList.add('border-danger');
                    message = 'Please select the required number of options for each question.';
                }
            });

            if (!anyAnswered && !anyAmount) {
                hasError = true;
                message = 'Please answer at least one question and enter an amount.';
            }

            if (hasError) {
                event.preventDefault();
                warningBox.textContent = message;
                warningBox.classList.remove('d-none');
                warningBox.scrollIntoView({ behavior: 'smooth', block: 'center' });
            } else {
                warningBox.classList.add('d-none');
                warningBox.textContent = '';
            }
        });

        updateTotals();
    </script>
    <script>
        const guessSavedModalEl = document.getElementById('guessSavedModal');
        if (guessSavedModalEl) {
            const guessSavedModal = new bootstrap.Modal(guessSavedModalEl);
            guessSavedModal.show();
        }
    </script>
    <?php if (!empty($postGuessModal)): ?>
        <script>
            const balanceModal = new bootstrap.Modal(document.getElementById('postGuessBalanceModal'));
            balanceModal.show();
        </script>
    <?php endif; ?>
</body>
</html>
