<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/db.php';

require_superadmin();
$pdo = db();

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
                                            echo htmlspecialchars($rewardStatusByGuess[$gid], ENT_QUOTES, 'UTF-8');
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
                                </tr>
                            <?php endforeach; ?>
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
</body>
</html>
