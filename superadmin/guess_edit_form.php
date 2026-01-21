<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/db.php';

require_superadmin();
$pdo = db();

$guessId = (int)($_GET['id'] ?? 0);
if ($guessId <= 0) {
    echo '<div class="alert alert-danger">Invalid guess.</div>';
    exit;
}

$stmt = $pdo->prepare('SELECT id FROM guesses WHERE id = ?');
$stmt->execute([$guessId]);
if (!$stmt->fetchColumn()) {
    echo '<div class="alert alert-warning">Guess not found.</div>';
    exit;
}

$stmt = $pdo->prepare('SELECT question_id, amount FROM guess_val WHERE guess_id = ?');
$stmt->execute([$guessId]);
$amountsByQuestion = [];
foreach ($stmt->fetchAll() as $row) {
    $amountsByQuestion[(int)$row['question_id']] = (float)$row['amount'];
}

$stmt = $pdo->prepare('SELECT question_id, options_id FROM guess_item WHERE guess_id = ?');
$stmt->execute([$guessId]);
$selectedByQuestion = [];
foreach ($stmt->fetchAll() as $row) {
    $selectedByQuestion[(int)$row['question_id']][] = (int)$row['options_id'];
}

$boards = $pdo->query('SELECT * FROM board ORDER BY id ASC')->fetchAll();
$questions = $pdo->query('SELECT * FROM questions ORDER BY id ASC')->fetchAll();
$options = $pdo->query('SELECT * FROM options ORDER BY id ASC')->fetchAll();

$questionsByBoard = [];
foreach ($questions as $question) {
    $questionsByBoard[$question['board_id']][] = $question;
}
$optionsByQuestion = [];
foreach ($options as $option) {
    $optionsByQuestion[$option['question_id']][] = $option;
}
?>
<?php if (!$boards): ?>
    <div class="alert alert-info">No boards available.</div>
<?php endif; ?>
<?php foreach ($boards as $board): ?>
    <div class="mb-4">
        <div class="fw-bold text-center mb-3"><?= htmlspecialchars($board['name'], ENT_QUOTES, 'UTF-8') ?></div>
        <?php $boardQuestions = $questionsByBoard[$board['id']] ?? []; ?>
        <?php if (!$boardQuestions): ?>
            <div class="text-muted">No questions.</div>
        <?php endif; ?>
        <?php foreach ($boardQuestions as $questionIndex => $question): ?>
            <?php
            $qid = (int)$question['id'];
            $selected = $selectedByQuestion[$qid] ?? [];
            $amount = $amountsByQuestion[$qid] ?? 0.0;
            $questionStatus = (int)$question['status'];
            if ($questionStatus !== 1 && empty($selected) && $amount <= 0) {
                continue;
            }
            ?>
            <div class="border rounded-3 p-3 mb-3 question-block" data-question-id="<?= $qid ?>" data-choice-number="<?= (int)$question['choice_number'] ?>">
                <div class="fw-semibold mb-2">
                    Q<?= $questionIndex + 1 ?>. <?= htmlspecialchars($question['context'], ENT_QUOTES, 'UTF-8') ?>
                    <span class="text-muted small">(Choose <?= (int)$question['choice_number'] ?>)</span>
                    <span class="text-muted small">(Factor- <?= htmlspecialchars((string)$question['factor'], ENT_QUOTES, 'UTF-8') ?>)</span>
                </div>
                <div class="row g-2 mb-3">
                    <?php foreach (($optionsByQuestion[$qid] ?? []) as $option): ?>
                        <?php
                        $oid = (int)$option['id'];
                        $checked = in_array($oid, $selected, true);
                        if ((int)$option['status'] !== 1 && !$checked) {
                            continue;
                        }
                        ?>
                        <div class="col-md-6 col-lg-3">
                            <div class="form-check">
                                <input class="form-check-input" type="checkbox" name="options[<?= $qid ?>][]" value="<?= $oid ?>" id="opt-edit-<?= $oid ?>" <?= $checked ? 'checked' : '' ?>>
                                <label class="form-check-label" for="opt-edit-<?= $oid ?>">
                                    <?= htmlspecialchars($option['item'], ENT_QUOTES, 'UTF-8') ?>
                                </label>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
                <div class="d-flex flex-wrap align-items-center gap-2 small text-muted">
                    <label class="form-label mb-0">Amount</label>
                    <input type="number" step="0.01" min="0" class="form-control form-control-sm question-amount" name="amount[<?= $qid ?>]" data-factor="<?= htmlspecialchars((string)$question['factor'], ENT_QUOTES, 'UTF-8') ?>" value="<?= htmlspecialchars(number_format($amount, 2, '.', ''), ENT_QUOTES, 'UTF-8') ?>" style="max-width: 70px;">
                    <span>After factor -</span>
                    <span class="factored-value">0</span>
                </div>
            </div>
        <?php endforeach; ?>
    </div>
<?php endforeach; ?>
