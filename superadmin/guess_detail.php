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

$stmt = $pdo->prepare('
    SELECT g.id, g.created_at, u.mobile
    FROM guesses g
    LEFT JOIN users u ON u.id = g.user_id
    WHERE g.id = ?
    LIMIT 1
');
$stmt->execute([$guessId]);
$guess = $stmt->fetch();
if (!$guess) {
    echo '<div class="alert alert-warning">Guess not found.</div>';
    exit;
}

$stmt = $pdo->prepare('
    SELECT gi.question_id, o.item
    FROM guess_item gi
    JOIN options o ON o.id = gi.options_id
    WHERE gi.guess_id = ?
    ORDER BY gi.id ASC
');
$stmt->execute([$guessId]);
$optionRows = $stmt->fetchAll();

$optionsByQuestion = [];
$optionIdByQuestion = [];
$questionIds = [];
foreach ($optionRows as $row) {
    $qid = (int)$row['question_id'];
    $questionIds[$qid] = $qid;
    $optionsByQuestion[$qid][] = $row['item'];
}

$questions = [];
if ($questionIds) {
    $inQuestions = implode(',', array_fill(0, count($questionIds), '?'));
    $stmt = $pdo->prepare("SELECT id, context, factor FROM questions WHERE id IN ($inQuestions)");
    $stmt->execute(array_values($questionIds));
    foreach ($stmt->fetchAll() as $row) {
        $questions[(int)$row['id']] = $row;
    }
}

$stmt = $pdo->prepare('SELECT question_id, amount, factored_amount FROM guess_val WHERE guess_id = ?');
$stmt->execute([$guessId]);
$amountRows = $stmt->fetchAll();
$amountsByQuestion = [];
$factoredByQuestion = [];
foreach ($amountRows as $row) {
    $amountsByQuestion[(int)$row['question_id']] = (float)$row['amount'];
    $factoredByQuestion[(int)$row['question_id']] = (float)$row['factored_amount'];
}

$totalAmount = 0.0;
$totalFactored = 0.0;
$rewardTotal = 0.0;
$correctByQuestion = [];
if ($questionIds) {
    $inQuestions = implode(',', array_fill(0, count($questionIds), '?'));
    $stmt = $pdo->prepare("SELECT question_id, id, item FROM options WHERE is_it_correct_ans = 1 AND question_id IN ($inQuestions)");
    $stmt->execute(array_values($questionIds));
    foreach ($stmt->fetchAll() as $row) {
        $qid = (int)$row['question_id'];
        $correctByQuestion[$qid][] = ['id' => (int)$row['id'], 'item' => $row['item']];
    }
}
?>
<div class="mb-3">
    <div class="fw-semibold">Guess #<?= (int)$guess['id'] ?></div>
    <div class="text-muted small">User: <?= htmlspecialchars($guess['mobile'] ?? 'Unknown', ENT_QUOTES, 'UTF-8') ?> · <?= htmlspecialchars($guess['created_at'] ?? '', ENT_QUOTES, 'UTF-8') ?></div>
</div>

<?php if (!$questionIds): ?>
    <div class="alert alert-info">No items found for this guess.</div>
<?php else: ?>
    <?php foreach ($questionIds as $qid): ?>
        <?php
        $question = $questions[$qid] ?? ['context' => 'Unknown question', 'factor' => 1];
        $opts = $optionsByQuestion[$qid] ?? [];
        $amount = $amountsByQuestion[$qid] ?? 0.0;
        $factored = $factoredByQuestion[$qid] ?? ($amount * (float)$question['factor']);
        $totalAmount += $amount;
        $totalFactored += $factored;
        $correctOptions = $correctByQuestion[$qid] ?? [];
        $correctItems = array_column($correctOptions, 'item');
        $selectedItems = $opts;
        $rewardEligible = false;
        if ($correctItems) {
            $sortedCorrect = $correctItems;
            $sortedSelected = $selectedItems;
            sort($sortedCorrect);
            sort($sortedSelected);
            if ($sortedCorrect === $sortedSelected) {
                $rewardEligible = true;
                $rewardTotal += $factored;
            }
        }
        ?>
        <div class="border rounded-3 p-3 mb-3">
            <div class="fw-semibold"><?= htmlspecialchars($question['context'], ENT_QUOTES, 'UTF-8') ?></div>
            <div class="small text-muted mb-2">Factor: <?= htmlspecialchars((string)$question['factor'], ENT_QUOTES, 'UTF-8') ?></div>
            <div class="mb-2">
                <?php if (!$correctItems): ?>
                    <?php foreach ($opts as $opt): ?>
                        <span class="badge text-bg-light me-1"><?= htmlspecialchars($opt, ENT_QUOTES, 'UTF-8') ?></span>
                    <?php endforeach; ?>
                    <span class="badge text-bg-secondary ms-2">Not set yet</span>
                <?php else: ?>
                    <?php foreach ($opts as $opt): ?>
                        <?php $isCorrect = in_array($opt, $correctItems, true); ?>
                        <span class="badge <?= $isCorrect ? 'text-bg-success' : 'text-bg-danger' ?> me-1">
                            <?= htmlspecialchars($opt, ENT_QUOTES, 'UTF-8') ?>
                        </span>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
            <div class="small text-muted">Amount: <?= number_format($amount, 2) ?> · Factored: <?= number_format($factored, 2) ?></div>
            <?php if ($correctItems): ?>
                <div class="small <?= $rewardEligible ? 'text-success' : 'text-danger' ?>">
                    <?= $rewardEligible ? 'Matched all correct answers.' : 'Did not match correct answers.' ?>
                </div>
            <?php endif; ?>
        </div>
    <?php endforeach; ?>
    <div class="fw-semibold">
        Total Amount: <?= number_format($totalAmount, 2) ?> · Total Factored: <?= number_format($totalFactored, 2) ?>
        · Reward
        <?php if (!$correctByQuestion): ?>
            <span class="text-muted">Not set yet</span>
        <?php else: ?>
            <?= number_format($rewardTotal, 2) ?>
        <?php endif; ?>
    </div>
<?php endif; ?>
