<?php
/*
 * finance.php – income and expense RECORDS (FR-024, BR-001, BR-004). No payments are processed.
 * Allowed: Fiscal committee officers (record + view) and executives (view only). Everyone else: denied.
 */
require __DIR__ . '/includes/config.php';
require __DIR__ . '/includes/auth.php';
require __DIR__ . '/includes/planner.php';

$user = require_login($pdo);
if (!is_fiscal($user) && !is_exec($user)) {
    log_activity($pdo, (int)$user['id'], 'ACCESS_DENIED', 'finance records');
    deny_page($user, 'Financial records are available to the Fiscal committee only.');
}
$canRecord = is_fiscal($user) && is_editor($user);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_editor($user);
    if (!$canRecord) { deny_page($user, 'Only Fiscal committee officers can record entries.'); }
    csrf_check();
    $type = $_POST['entry_type'] ?? '';  $amount = $_POST['amount'] ?? '';
    $date = $_POST['entry_date'] ?? '';  $desc   = trim($_POST['description'] ?? '');
    if (!in_array($type, ['Income', 'Expense'], true))      { flash('error', 'Choose Income or Expense.'); }
    elseif (!is_numeric($amount) || (float)$amount <= 0 || (float)$amount > 99999999) { flash('error', 'The amount must be a number greater than 0.'); }
    elseif (!valid_date($date))                              { flash('error', 'Choose a valid date.'); }
    elseif (mb_strlen($desc) > 200)                          { flash('error', 'The description is too long (max 200).'); }
    else {
        $pdo->prepare('INSERT INTO financial_records (entry_type, amount, entry_date, description, committee_id, recorded_by) VALUES (:t,:a,:d,:x,:c,:u)')
            ->execute([':t' => $type, ':a' => round((float)$amount, 2), ':d' => $date, ':x' => $desc, ':c' => $user['committee_id'], ':u' => $user['id']]);
        log_activity($pdo, (int)$user['id'], 'FINANCE_ENTRY', $type . ' ' . money($amount));
        flash('success', $type . ' of PHP ' . money($amount) . ' recorded.');
    }
    redirect('finance.php');
}

$from = $_GET['from'] ?? ''; $to = $_GET['to'] ?? '';
if (!valid_date($from)) { $from = ''; }
if (!valid_date($to))   { $to = ''; }
$where = ['1=1']; $params = [];
if ($from !== '') { $where[] = 'f.entry_date >= :f'; $params[':f'] = $from; }
if ($to !== '')   { $where[] = 'f.entry_date <= :t'; $params[':t'] = $to; }
$stmt = $pdo->prepare('SELECT f.*, u.full_name AS recorder FROM financial_records f JOIN users u ON u.id = f.recorded_by WHERE ' . implode(' AND ', $where) . ' ORDER BY f.entry_date DESC, f.id DESC LIMIT 200');
$stmt->execute($params);
$rows = $stmt->fetchAll();
$income = $expense = 0.0;
foreach ($rows as $r) { if ($r['entry_type'] === 'Income') { $income += $r['amount']; } else { $expense += $r['amount']; } }

$pageTitle = 'Finance';
require __DIR__ . '/includes/header.php';
?>

<main class="page">
    <?php render_flash(); ?>
    <h1>Financial Records</h1>
    <p class="note">Records only: no online payment or real transactions happen here (BR-004).</p>
    <?php if (is_exec($user)): ?><p class="exec-note">View-only role: you can follow the records but not add or change them.</p><?php endif; ?>

    <div class="stats">
        <div class="stat"><strong>PHP <?= money($income) ?></strong><span>Income (shown entries)</span></div>
        <div class="stat"><strong>PHP <?= money($expense) ?></strong><span>Expenses (shown entries)</span></div>
        <div class="stat"><strong>PHP <?= money($income - $expense) ?></strong><span>Balance</span></div>
    </div>

    <?php if ($canRecord): ?>
    <section class="create-box" aria-labelledby="fin-title">
        <h2 id="fin-title">Add an entry</h2>
        <form method="post">
            <?= csrf_field() ?>
            <div class="form-grid">
                <div><label for="entry_type">Type</label><select id="entry_type" name="entry_type" required><option>Income</option><option>Expense</option></select></div>
                <div><label for="amount">Amount (PHP)</label><input type="number" id="amount" name="amount" min="0.01" step="0.01" required></div>
                <div><label for="entry_date">Date</label><input type="date" id="entry_date" name="entry_date" value="<?= e(date('Y-m-d')) ?>" required></div>
                <div class="full"><label for="description">Description</label><input type="text" id="description" name="description" maxlength="200"></div>
            </div>
            <p><button type="submit">Save entry</button></p>
        </form>
    </section>
    <?php endif; ?>

    <form method="get" class="filters">
        <div><label for="from">From</label><input type="date" id="from" name="from" value="<?= e($from) ?>"></div>
        <div><label for="to">To</label><input type="date" id="to" name="to" value="<?= e($to) ?>"></div>
        <div class="filter-buttons"><button type="submit" class="btn-small">Filter</button><a class="button-link btn-light" href="finance.php">Clear</a></div>
    </form>

    <?php if (!$rows): ?><p class="empty">No entries.</p><?php else: ?>
    <div class="table-wrap"><table>
        <thead><tr><th>Date</th><th>Type</th><th>Description</th><th>Amount (PHP)</th><th>Recorded by</th></tr></thead>
        <tbody>
        <?php foreach ($rows as $r): ?>
            <tr><td data-label="Date"><?= e($r['entry_date']) ?></td><td data-label="Type"><?= e($r['entry_type']) ?></td>
                <td data-label="Description"><?= e($r['description'] ?: '—') ?></td><td data-label="Amount"><?= money($r['amount']) ?></td>
                <td data-label="Recorded by"><?= e($r['recorder']) ?></td></tr>
        <?php endforeach; ?>
        </tbody></table></div>
    <?php endif; ?>
</main>

<?php require __DIR__ . '/includes/footer.php'; ?>
