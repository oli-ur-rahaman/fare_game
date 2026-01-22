<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/db.php';

if (current_role() !== 3) {
    header('Location: ' . BASE_PATH . '/login.php');
    exit;
}

$pdo = db();
$userId = (int)($_SESSION['user_id'] ?? 0);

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

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    try {
        if ($action === 'add_recharge') {
            $amount = (float)($_POST['amount'] ?? 0);
            $tnxNum = trim($_POST['tnx_num'] ?? '');
            if ($amount <= 0 || $tnxNum === '') {
                throw new RuntimeException('Amount and transaction number are required.');
            }
            $stmt = $pdo->prepare('INSERT INTO recharge (user_id, amount, tnx_num, status) VALUES (?, ?, ?, 0)');
            $stmt->execute([$userId, $amount, $tnxNum]);
            flash('Recharge submitted for approval.');
        } elseif ($action === 'post_guess') {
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

            $stmt = $pdo->prepare('SELECT COALESCE(SUM(amount),0) FROM recharge WHERE user_id = ? AND status = 1');
            $stmt->execute([$userId]);
            $balance = (float)$stmt->fetchColumn();
            $stmt = $pdo->prepare('SELECT COALESCE(SUM(amount),0) FROM guess_val WHERE user_id = ?');
            $stmt->execute([$userId]);
            $spent = (float)$stmt->fetchColumn();
            $availableBalance = $balance - $spent;

            $totalAmount = 0.0;
            foreach ($amountsByQuestion as $amountRaw) {
                $totalAmount += (float)$amountRaw;
            }
            if ($totalAmount > $availableBalance) {
                throw new RuntimeException('Insufficient balance for this guess.');
            }

            $pdo->beginTransaction();
            $stmt = $pdo->prepare('INSERT INTO guesses (user_id) VALUES (?)');
            $stmt->execute([$userId]);
            $guessId = (int)$pdo->lastInsertId();

            foreach ($amountsByQuestion as $qid => $amountRaw) {
                $qid = (int)$qid;
                $amount = (float)$amountRaw;
                $selected = $optionsByQuestion[$qid] ?? [];
                if ($amount > 0 && empty($selected)) {
                    throw new RuntimeException('Please select options for every question with an amount.');
                }
            }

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
            flash("Guess saved successfully. Guess ID: {$guessId}.");
            set_flash_popup("Your guess id is {$guessId}. Your guess is saved successfully.");
        }
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        flash('Action failed: ' . $e->getMessage(), 'danger');
    }
    header('Location: ' . BASE_PATH . '/my_guess.php');
    exit;
}

$flash = take_flash();
$flashPopup = take_flash_popup();

$stmt = $pdo->prepare('SELECT COALESCE(SUM(amount),0) FROM recharge WHERE user_id = ? AND status = 1');
$stmt->execute([$userId]);
$totalRecharge = (float)$stmt->fetchColumn();
$stmt = $pdo->prepare('SELECT COALESCE(SUM(amount),0) FROM guess_val WHERE user_id = ?');
$stmt->execute([$userId]);
$totalGuessAmount = (float)$stmt->fetchColumn();
$balance = $totalRecharge - $totalGuessAmount;

$stmt = $pdo->prepare('SELECT id, amount, tnx_num, status, created_at FROM recharge WHERE user_id = ? ORDER BY id DESC');
$stmt->execute([$userId]);
$recharges = $stmt->fetchAll();

$stmt = $pdo->prepare('SELECT id, created_at FROM guesses WHERE user_id = ? ORDER BY created_at DESC');
$stmt->execute([$userId]);
$guesses = $stmt->fetchAll();

$guessIds = array_column($guesses, 'id');
$spendingByGuess = [];
$factoredByGuessQuestion = [];
$questionsByGuess = [];
$selectedByGuessQuestion = [];
$correctByQuestion = [];
$rewardByGuess = [];
$rewardStatusByGuess = [];

if ($guessIds) {
    $inGuesses = implode(',', array_fill(0, count($guessIds), '?'));

    $stmt = $pdo->prepare("SELECT guess_id, SUM(amount) AS total_amount FROM guess_val WHERE user_id = ? AND guess_id IN ($inGuesses) GROUP BY guess_id");
    $stmt->execute(array_merge([$userId], $guessIds));
    foreach ($stmt->fetchAll() as $row) {
        $spendingByGuess[(int)$row['guess_id']] = (float)$row['total_amount'];
    }

    $stmt = $pdo->prepare("SELECT guess_id, question_id, amount, factored_amount FROM guess_val WHERE user_id = ? AND guess_id IN ($inGuesses)");
    $stmt->execute(array_merge([$userId], $guessIds));
    foreach ($stmt->fetchAll() as $row) {
        $gid = (int)$row['guess_id'];
        $qid = (int)$row['question_id'];
        $questionsByGuess[$gid][$qid] = true;
        $factoredByGuessQuestion[$gid][$qid] = (float)$row['factored_amount'];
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
            }
        }
        if ($notSet) {
            $rewardStatusByGuess[$gid] = 'Not set yet';
        } else {
            $rewardByGuess[$gid] = $rewardTotal;
        }
    }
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
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>My Guess</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Manrope:wght@400;600;700&display=swap" rel="stylesheet">
    <style>
        body {
            font-family: "Manrope", sans-serif;
            background: linear-gradient(120deg, #f8fafc, #ecfeff);
            min-height: 100vh;
        }
        .card {
            border: 0;
            box-shadow: 0 16px 30px rgba(15, 23, 42, 0.1);
        }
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
</head>
<body>
    <nav class="navbar navbar-expand-lg bg-white border-bottom">
        <div class="container-fluid">
            <span class="navbar-brand fw-bold">My Guess</span>
            <div class="ms-auto d-flex gap-2">
                <button class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#postGuessModal">Post a Guess</button>
                <a class="btn btn-outline-secondary btn-sm" href="<?= htmlspecialchars(BASE_PATH, ENT_QUOTES, 'UTF-8') ?>/profile.php">Profile</a>
                <a class="btn btn-outline-danger btn-sm" href="<?= htmlspecialchars(BASE_PATH, ENT_QUOTES, 'UTF-8') ?>/logout.php">Logout</a>
                <a class="btn btn-outline-secondary btn-sm" href="<?= htmlspecialchars(BASE_PATH, ENT_QUOTES, 'UTF-8') ?>/index.php">Back</a>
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
                <div class="card p-4 h-100">
                    <h2 class="h6 text-uppercase text-muted mb-3">Transaction</h2>
                    <div class="mb-3">
                        <div class="fw-semibold">Current Balance</div>
                        <div class="display-6 fw-bold"><?= number_format($balance, 2) ?></div>
                    </div>
                    <form method="post" class="mb-4">
                        <input type="hidden" name="action" value="add_recharge">
                        <div class="mb-2">
                            <label class="form-label">Amount</label>
                            <input type="number" step="0.01" min="0" name="amount" class="form-control" required>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Transaction No</label>
                            <input type="text" name="tnx_num" class="form-control" required>
                        </div>
                        <button class="btn btn-outline-primary w-100" type="submit">Add Balance</button>
                    </form>
                    <div class="small text-muted">Pending and rejected recharges are not counted in balance.</div>
                </div>
            </div>

            <div class="col-lg-8">
                <div class="card p-4 mb-4">
                    <h2 class="h6 text-uppercase text-muted mb-3">My Guesses</h2>
                    <?php if (!$guesses): ?>
                        <div class="alert alert-info mb-0">No guesses yet.</div>
                    <?php else: ?>
                        <div class="table-responsive">
                            <table class="table align-middle">
                                <thead>
                                    <tr>
                                        <th>ID</th>
                                        <th>Created</th>
                                        <th>Spending</th>
                                        <th>Reward</th>
                                        <th>View</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($guesses as $guess): ?>
                                        <tr>
                                            <td><?= (int)$guess['id'] ?></td>
                                            <td><?= htmlspecialchars($guess['created_at'] ?? '', ENT_QUOTES, 'UTF-8') ?></td>
                                            <td><?= number_format((float)($spendingByGuess[(int)$guess['id']] ?? 0), 2) ?></td>
                                            <td>
                                                <?php
                                                $gid = (int)$guess['id'];
                                                if (isset($rewardStatusByGuess[$gid])) {
                                                    echo htmlspecialchars($rewardStatusByGuess[$gid], ENT_QUOTES, 'UTF-8');
                                                } else {
                                                    echo number_format((float)($rewardByGuess[$gid] ?? 0), 2);
                                                }
                                                ?>
                                            </td>
                                            <td>
                                                <button class="btn btn-sm btn-outline-primary view-guess" data-guess-id="<?= (int)$guess['id'] ?>">View</button>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                    <?php
                                    $totalSpending = 0.0;
                                    $totalReward = 0.0;
                                    foreach ($guesses as $guess) {
                                        $gid = (int)$guess['id'];
                                        $totalSpending += (float)($spendingByGuess[$gid] ?? 0);
                                        if (isset($rewardStatusByGuess[$gid])) {
                                            continue;
                                        }
                                        $totalReward += (float)($rewardByGuess[$gid] ?? 0);
                                    }
                                    ?>
                                    <tr class="table-light fw-semibold">
                                        <td colspan="2">Total</td>
                                        <td><?= number_format($totalSpending, 2) ?></td>
                                        <td><?= number_format($totalReward, 2) ?></td>
                                        <td></td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                </div>

                <div class="card p-4">
                    <h2 class="h6 text-uppercase text-muted mb-3">My Recharges</h2>
                    <?php if (!$recharges): ?>
                        <div class="alert alert-info mb-0">No recharges yet.</div>
                    <?php else: ?>
                        <?php
                        $rechargeTotal = 0.0;
                        foreach ($recharges as $recharge) {
                            $rechargeTotal += (float)$recharge['amount'];
                        }
                        ?>
                        <div class="table-responsive">
                            <table class="table align-middle">
                                <thead>
                                    <tr>
                                        <th>ID</th>
                                        <th>Amount</th>
                                        <th>Txn</th>
                                        <th>Status</th>
                                        <th>Created</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($recharges as $recharge): ?>
                                        <tr>
                                            <td><?= (int)$recharge['id'] ?></td>
                                            <td><?= number_format((float)$recharge['amount'], 2) ?></td>
                                            <td><?= htmlspecialchars($recharge['tnx_num'], ENT_QUOTES, 'UTF-8') ?></td>
                                            <td>
                                                <?php
                                                $status = (int)$recharge['status'];
                                                echo $status === 1 ? 'Accepted' : ($status === 2 ? 'Rejected' : 'Pending');
                                                ?>
                                            </td>
                                            <td><?= htmlspecialchars($recharge['created_at'] ?? '', ENT_QUOTES, 'UTF-8') ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                    <tr class="table-light fw-semibold">
                                        <td colspan="1">Total</td>
                                        <td><?= number_format($rechargeTotal, 2) ?></td>
                                        <td colspan="3"></td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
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
                                                        <input class="form-check-input" type="checkbox" name="options[<?= (int)$question['id'] ?>][]" value="<?= (int)$option['id'] ?>" id="opt-user-<?= (int)$option['id'] ?>">
                                                        <label class="form-check-label" for="opt-user-<?= (int)$option['id'] ?>">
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
                        <div class="d-flex justify-content-between w-100 mb-3">
                            <div class="fw-semibold">Balance: <span id="balanceAvailable"><?= number_format($balance, 2) ?></span></div>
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
                    const response = await fetch(`<?= htmlspecialchars(BASE_PATH, ENT_QUOTES, 'UTF-8') ?>/my_guess_detail.php?id=${id}`);
                    detailBody.innerHTML = await response.text();
                } catch (error) {
                    detailBody.innerHTML = '<div class="alert alert-danger">Failed to load guess.</div>';
                }
            });
        });
    </script>
    <script>
        const amountInputs = document.querySelectorAll('.question-amount');
        const totalAmountEl = document.getElementById('totalAmount');
        const totalFactoredEl = document.getElementById('totalFactored');
        const balanceAvailableEl = document.getElementById('balanceAvailable');
        const balanceAvailable = parseFloat(balanceAvailableEl.textContent.replace(/,/g, '')) || 0;
        const warningBox = document.getElementById('postGuessWarning');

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

            if (totalAmount > balanceAvailable) {
                warningBox.textContent = 'Insufficient balance for this guess.';
                warningBox.classList.remove('d-none');
            } else {
                warningBox.classList.add('d-none');
                warningBox.textContent = '';
            }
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
        postGuessForm.addEventListener('submit', (event) => {
            let hasError = false;
            let message = '';
            let anyAnswered = false;
            let anyAmount = false;
            let totalAmount = 0;
            document.querySelectorAll('.question-block').forEach((block) => {
                block.classList.remove('border-danger');
                const checked = block.querySelectorAll('.form-check-input:checked');
                const maxChoice = parseInt(block.dataset.choiceNumber || '0', 10);
                const amountInput = block.querySelector('.question-amount');
                const amount = amountInput ? toNumber(amountInput.value) : 0;
                totalAmount += amount;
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
            if (totalAmount > balanceAvailable) {
                hasError = true;
                message = 'Insufficient balance for this guess.';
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
</body>
</html>
