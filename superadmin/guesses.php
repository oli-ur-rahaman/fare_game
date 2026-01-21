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

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    try {
        if ($action === 'delete_guess') {
            $guessId = (int)($_POST['guess_id'] ?? 0);
            if ($guessId <= 0) {
                throw new RuntimeException('Invalid guess.');
            }
            $pdo->beginTransaction();
            $pdo->prepare('DELETE FROM guess_item WHERE guess_id = ?')->execute([$guessId]);
            $pdo->prepare('DELETE FROM guess_val WHERE guess_id = ?')->execute([$guessId]);
            $pdo->prepare('DELETE FROM guesses WHERE id = ?')->execute([$guessId]);
            $pdo->commit();
            flash('Guess deleted.');
        } elseif ($action === 'edit_guess') {
            $guessId = (int)($_POST['guess_id'] ?? 0);
            if ($guessId <= 0) {
                throw new RuntimeException('Invalid guess.');
            }
            $stmt = $pdo->prepare('SELECT user_id FROM guesses WHERE id = ?');
            $stmt->execute([$guessId]);
            $userId = (int)($stmt->fetchColumn() ?? 0);
            if ($userId <= 0) {
                throw new RuntimeException('Guess not found.');
            }

            $optionsByQuestion = $_POST['options'] ?? [];
            $amountsByQuestion = $_POST['amount'] ?? [];
            $questionIds = array_unique(array_merge(array_keys($optionsByQuestion), array_keys($amountsByQuestion)));
            $questionIds = array_map('intval', $questionIds);

            $anyAnswered = false;
            foreach ($optionsByQuestion as $opts) {
                if (!empty($opts)) {
                    $anyAnswered = true;
                    break;
                }
            }
            if (!$anyAnswered) {
                throw new RuntimeException('Please answer at least one question.');
            }

            $stmt = $pdo->prepare('SELECT DISTINCT question_id FROM guess_val WHERE guess_id = ?');
            $stmt->execute([$guessId]);
            $existingQuestions = array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));

            $pdo->beginTransaction();
            $answeredQuestionIds = [];
            foreach ($questionIds as $qid) {
                $selectedOptions = array_values(array_filter(array_map('intval', (array)($optionsByQuestion[$qid] ?? []))));
                $amount = (float)($amountsByQuestion[$qid] ?? 0);

                if (!$selectedOptions && $amount <= 0) {
                    continue;
                }
                if ($selectedOptions && $amount <= 0) {
                    throw new RuntimeException('Please enter an amount for every answered question.');
                }
                if ($amount > 0 && !$selectedOptions) {
                    throw new RuntimeException('Please select options for every question with an amount.');
                }

                $stmt = $pdo->prepare('SELECT choice_number, factor FROM questions WHERE id = ?');
                $stmt->execute([$qid]);
                $question = $stmt->fetch();
                if (!$question) {
                    throw new RuntimeException('Invalid question selected.');
                }
                $choiceNumber = (int)$question['choice_number'];
                if ($choiceNumber > 0 && count($selectedOptions) !== $choiceNumber) {
                    throw new RuntimeException('Please select the required number of options for each question.');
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

                if (in_array($qid, $existingQuestions, true)) {
                    $stmt = $pdo->prepare('UPDATE guess_val SET amount = ?, factored_amount = ?, user_id = ? WHERE guess_id = ? AND question_id = ?');
                    $stmt->execute([$amount, $factored, $userId, $guessId, $qid]);
                } else {
                    $stmt = $pdo->prepare('INSERT INTO guess_val (guess_id, question_id, user_id, amount, factored_amount) VALUES (?, ?, ?, ?, ?)');
                    $stmt->execute([$guessId, $qid, $userId, $amount, $factored]);
                }

                $pdo->prepare('DELETE FROM guess_item WHERE guess_id = ? AND question_id = ?')->execute([$guessId, $qid]);
                $stmt = $pdo->prepare('INSERT INTO guess_item (guess_id, question_id, options_id) VALUES (?, ?, ?)');
                foreach ($selectedOptions as $optionId) {
                    $stmt->execute([$guessId, $qid, $optionId]);
                }

                $answeredQuestionIds[] = $qid;
            }

            foreach ($existingQuestions as $qid) {
                if (!in_array($qid, $answeredQuestionIds, true)) {
                    $pdo->prepare('DELETE FROM guess_item WHERE guess_id = ? AND question_id = ?')->execute([$guessId, $qid]);
                    $pdo->prepare('DELETE FROM guess_val WHERE guess_id = ? AND question_id = ?')->execute([$guessId, $qid]);
                }
            }

            $pdo->commit();
            flash('Guess updated.');
        }
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        flash('Action failed: ' . $e->getMessage(), 'danger');
    }
    header('Location: ' . BASE_PATH . '/superadmin/guesses.php');
    exit;
}

$flash = take_flash();

$stmt = $pdo->query('
    SELECT g.id, g.created_at, g.user_id, u.mobile
    FROM guesses g
    LEFT JOIN users u ON u.id = g.user_id
    ORDER BY g.created_at DESC
');
$guesses = $stmt->fetchAll();

$guessIds = array_column($guesses, 'id');
$spendingByGuess = [];
$factoredByGuessQuestion = [];
$questionsByGuess = [];
$selectedByGuessQuestion = [];
$correctByQuestion = [];
$rewardByGuess = [];
$rewardStatusByGuess = [];
$totalRecharge = 0.0;
$totalExpenditure = 0.0;
$totalFactored = 0.0;
$totalRewards = 0.0;

$stmt = $pdo->query('SELECT COALESCE(SUM(amount),0) FROM recharge WHERE status = 1');
$totalRecharge = (float)$stmt->fetchColumn();

if ($guessIds) {
    $inGuesses = implode(',', array_fill(0, count($guessIds), '?'));

    $stmt = $pdo->prepare("SELECT guess_id, SUM(amount) AS total_amount FROM guess_val WHERE guess_id IN ($inGuesses) GROUP BY guess_id");
    $stmt->execute($guessIds);
    foreach ($stmt->fetchAll() as $row) {
        $spendingByGuess[(int)$row['guess_id']] = (float)$row['total_amount'];
    }

    $stmt = $pdo->prepare("SELECT guess_id, question_id, factored_amount FROM guess_val WHERE guess_id IN ($inGuesses)");
    $stmt->execute($guessIds);
    foreach ($stmt->fetchAll() as $row) {
        $gid = (int)$row['guess_id'];
        $qid = (int)$row['question_id'];
        $questionsByGuess[$gid][$qid] = true;
        $factoredByGuessQuestion[$gid][$qid] = (float)$row['factored_amount'];
        $totalFactored += (float)$row['factored_amount'];
    }

    $stmt = $pdo->prepare("SELECT guess_id, question_id, options_id FROM guess_item WHERE guess_id IN ($inGuesses)");
    $stmt->execute($guessIds);
    foreach ($stmt->fetchAll() as $row) {
        $gid = (int)$row['guess_id'];
        $qid = (int)$row['question_id'];
        $selectedByGuessQuestion[$gid][$qid][] = (int)$row['options_id'];
    }

    $questionIds = [];
    foreach ($questionsByGuess as $gid => $questions) {
        foreach ($questions as $qid => $unused) {
            $questionIds[$qid] = $qid;
        }
    }
    if ($questionIds) {
        $inQuestions = implode(',', array_fill(0, count($questionIds), '?'));
        $stmt = $pdo->prepare("SELECT question_id, id FROM options WHERE is_it_correct_ans = 1 AND question_id IN ($inQuestions)");
        $stmt->execute(array_values($questionIds));
        foreach ($stmt->fetchAll() as $row) {
            $qid = (int)$row['question_id'];
            $correctByQuestion[$qid][] = (int)$row['id'];
        }
    }

    foreach ($spendingByGuess as $amount) {
        $totalExpenditure += (float)$amount;
    }

    foreach ($guesses as $guess) {
        $gid = (int)$guess['id'];
        $rewardTotal = 0.0;
        $notSet = false;
        foreach (array_keys($questionsByGuess[$gid] ?? []) as $qid) {
            $correct = $correctByQuestion[$qid] ?? [];
            if (!$correct) {
                $notSet = true;
                break;
            }
            $selected = $selectedByGuessQuestion[$gid][$qid] ?? [];
            sort($correct);
            sort($selected);
            if ($correct === $selected) {
                $rewardTotal += $factoredByGuessQuestion[$gid][$qid] ?? 0.0;
                $totalRewards += $factoredByGuessQuestion[$gid][$qid] ?? 0.0;
            }
        }
        if ($notSet) {
            $rewardStatusByGuess[$gid] = '<span class="text-danger">Not set yet</span>';
        } else {
            $rewardByGuess[$gid] = $rewardTotal;
        }
    }
}
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Guesses</title>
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
            <span class="navbar-brand fw-bold">Guesses</span>
            <div class="ms-auto">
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
                    <div class="text-uppercase small text-muted">Finance</div>
                    <div class="h5 fw-bold mb-0">Totals</div>
                </div>
                <div class="d-flex flex-wrap gap-4">
                    <div>
                        <div class="small text-muted">Total Recharge</div>
                        <div class="fw-semibold"><?= number_format($totalRecharge, 2) ?></div>
                    </div>
                    <div>
                        <div class="small text-muted">Total Expenditure</div>
                        <div class="fw-semibold"><?= number_format($totalExpenditure, 2) ?></div>
                    </div>
                    <div>
                        <div class="small text-muted">Total Factored</div>
                        <div class="fw-semibold"><?= number_format($totalFactored, 2) ?></div>
                    </div>
                    <div>
                        <div class="small text-muted">Total Rewards</div>
                        <div class="fw-semibold"><?= number_format($totalRewards, 2) ?></div>
                    </div>
                </div>
            </div>
        </div>

        <div class="card p-4">
            <?php if (!$guesses): ?>
                <div class="alert alert-info mb-0">No guesses found.</div>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table align-middle">
                        <thead>
                            <tr>
                                <th>ID</th>
                                <th>User Mobile</th>
                                <th>Created</th>
                                <th>Spending</th>
                                <th>Reward</th>
                                <th>View</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($guesses as $guess): ?>
                                <tr>
                                    <td><?= (int)$guess['id'] ?></td>
                                    <td><?= htmlspecialchars($guess['mobile'] ?? 'Unknown', ENT_QUOTES, 'UTF-8') ?></td>
                                    <td><?= htmlspecialchars($guess['created_at'] ?? '', ENT_QUOTES, 'UTF-8') ?></td>
                                    <td><?= number_format((float)($spendingByGuess[(int)$guess['id']] ?? 0), 2) ?></td>
                                    <td>
                                        <?php
                                        $gid = (int)$guess['id'];
                                        if (isset($rewardStatusByGuess[$gid])) {
                                            echo $rewardStatusByGuess[$gid];
                                        } else {
                                            echo number_format((float)($rewardByGuess[$gid] ?? 0), 2);
                                        }
                                        ?>
                                    </td>
                                    <td>
                                        <button class="btn btn-sm btn-outline-primary view-guess" data-guess-id="<?= (int)$guess['id'] ?>">
                                            View
                                        </button>
                                    </td>
                                    <td class="d-flex gap-2">
                                        <button class="btn btn-sm btn-outline-secondary edit-guess" data-guess-id="<?= (int)$guess['id'] ?>">Edit</button>
                                        <form method="post" onsubmit="return confirm('Delete this guess?')">
                                            <input type="hidden" name="action" value="delete_guess">
                                            <input type="hidden" name="guess_id" value="<?= (int)$guess['id'] ?>">
                                            <button class="btn btn-sm btn-outline-danger" type="submit">Delete</button>
                                        </form>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                            <?php
                            $tableTotalSpending = 0.0;
                            $tableTotalReward = 0.0;
                            foreach ($guesses as $guess) {
                                $gid = (int)$guess['id'];
                                $tableTotalSpending += (float)($spendingByGuess[$gid] ?? 0);
                                if (isset($rewardStatusByGuess[$gid])) {
                                    continue;
                                }
                                $tableTotalReward += (float)($rewardByGuess[$gid] ?? 0);
                            }
                            ?>
                            <tr class="table-light fw-semibold">
                                <td colspan="3">Total</td>
                                <td><?= number_format($tableTotalSpending, 2) ?></td>
                                <td><?= number_format($tableTotalReward, 2) ?></td>
                                <td colspan="2"></td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <div class="modal fade" id="guessDetailModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-scrollable">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Guess Details</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body" id="guessDetailBody">
                    <div class="text-muted">Loading...</div>
                </div>
            </div>
        </div>
    </div>

    <div class="modal fade" id="editGuessModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-xl modal-dialog-scrollable">
            <div class="modal-content">
                <form method="post" id="editGuessForm">
                    <input type="hidden" name="action" value="edit_guess">
                    <input type="hidden" name="guess_id" id="editGuessId">
                    <div class="modal-header">
                        <h5 class="modal-title">Edit Guess</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body" id="editGuessBody">
                        <div class="text-muted">Loading...</div>
                    </div>
                    <div class="modal-footer d-flex flex-column align-items-stretch">
                        <div id="editGuessWarning" class="alert alert-danger d-none mb-2"></div>
                        <div class="d-flex justify-content-between w-100 mb-2">
                            <div class="fw-semibold">Total Amount: <span id="editTotalAmount">0</span></div>
                            <div class="fw-semibold">Total Factored Amount: <span id="editTotalFactored">0</span></div>
                        </div>
                        <div class="d-flex gap-2">
                            <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                            <button type="submit" class="btn btn-success">Save</button>
                        </div>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        const modalElement = document.getElementById('guessDetailModal');
        const modal = new bootstrap.Modal(modalElement);
        const detailBody = document.getElementById('guessDetailBody');

        document.querySelectorAll('.view-guess').forEach((button) => {
            button.addEventListener('click', async () => {
                const id = button.dataset.guessId;
                detailBody.innerHTML = '<div class="text-muted">Loading...</div>';
                modal.show();
                try {
                    const response = await fetch(`<?= htmlspecialchars(BASE_PATH, ENT_QUOTES, 'UTF-8') ?>/superadmin/guess_detail.php?id=${id}`);
                    detailBody.innerHTML = await response.text();
                } catch (error) {
                    detailBody.innerHTML = '<div class="alert alert-danger">Failed to load guess.</div>';
                }
            });
        });
    </script>
    <style>
        #editGuessModal .modal-body {
            max-height: 70vh;
            overflow-y: auto;
        }
    </style>
    <script>
        const editModalEl = document.getElementById('editGuessModal');
        const editModal = new bootstrap.Modal(editModalEl);
        const editBody = document.getElementById('editGuessBody');
        const editGuessIdInput = document.getElementById('editGuessId');
        const editWarning = document.getElementById('editGuessWarning');
        const editTotalAmountEl = document.getElementById('editTotalAmount');
        const editTotalFactoredEl = document.getElementById('editTotalFactored');

        function toNumber(value) {
            const num = parseFloat(value);
            return Number.isFinite(num) ? num : 0;
        }

        function wireEditForm() {
            const amountInputs = editBody.querySelectorAll('.question-amount');
            const questionBlocks = editBody.querySelectorAll('.question-block');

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
                editTotalAmountEl.textContent = totalAmount.toFixed(2);
                editTotalFactoredEl.textContent = totalFactored.toFixed(2);
            }

            amountInputs.forEach((input) => input.addEventListener('input', updateTotals));

            questionBlocks.forEach((block) => {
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

            const form = document.getElementById('editGuessForm');
            form.addEventListener('submit', (event) => {
                let hasError = false;
                let message = '';
                let anyAnswered = false;
                questionBlocks.forEach((block) => {
                    block.classList.remove('border-danger');
                    const checked = block.querySelectorAll('.form-check-input:checked');
                    const maxChoice = parseInt(block.dataset.choiceNumber || '0', 10);
                    const amountInput = block.querySelector('.question-amount');
                    const amount = amountInput ? toNumber(amountInput.value) : 0;
                    if (checked.length > 0) {
                        anyAnswered = true;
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

                if (!anyAnswered) {
                    hasError = true;
                    message = 'Please answer at least one question.';
                }

                if (hasError) {
                    event.preventDefault();
                    editWarning.textContent = message;
                    editWarning.classList.remove('d-none');
                    editWarning.scrollIntoView({ behavior: 'smooth', block: 'center' });
                } else {
                    editWarning.classList.add('d-none');
                    editWarning.textContent = '';
                }
            }, { once: true });

            updateTotals();
        }

        document.querySelectorAll('.edit-guess').forEach((button) => {
            button.addEventListener('click', async () => {
                const id = button.dataset.guessId;
                editGuessIdInput.value = id;
                editBody.innerHTML = '<div class="text-muted">Loading...</div>';
                editWarning.classList.add('d-none');
                editWarning.textContent = '';
                editTotalAmountEl.textContent = '0';
                editTotalFactoredEl.textContent = '0';
                editModal.show();
                try {
                    const response = await fetch(`<?= htmlspecialchars(BASE_PATH, ENT_QUOTES, 'UTF-8') ?>/superadmin/guess_edit_form.php?id=${id}`);
                    editBody.innerHTML = await response.text();
                    wireEditForm();
                } catch (error) {
                    editBody.innerHTML = '<div class="alert alert-danger">Failed to load guess form.</div>';
                }
            });
        });
    </script>
</body>
</html>
