<?php
/*
 * reports.php – activity, attendance and financial reports for a period (FR-022, FR-025).
 * Totals are calculated from the saved records. Financial reports: Fiscal officers and executives only.
 * The report appears on screen; "Print / Save as PDF" uses the browser's print dialog.
 */
require __DIR__ . '/includes/config.php';
require __DIR__ . '/includes/auth.php';
require __DIR__ . '/includes/planner.php';

$user     = require_login($pdo);
$seeAll   = in_array($user['role'], ['admin', 'executive'], true);
$canMoney = is_fiscal($user) || is_exec($user);

$types = ['accomplishment' => 'Accomplishment report', 'activity' => 'Activity report', 'attendance' => 'Attendance report'];
if ($canMoney) { $types['financial'] = 'Financial report'; }

$committees = $pdo->query('SELECT id, name FROM committees ORDER BY name')->fetchAll();

$type = $_GET['type'] ?? 'accomplishment';
if ($type === 'financial' && !$canMoney) {                         // BR-001: blocked for other committees
    log_activity($pdo, (int)$user['id'], 'ACCESS_DENIED', 'financial report');
    deny_page($user, 'Financial reports are available to the Fiscal committee only.');
}
if (!isset($types[$type])) { $type = 'accomplishment'; }
$from = $_GET['from'] ?? date('Y-m-01');
$to   = $_GET['to']   ?? date('Y-m-t');
$cid  = (int)($_GET['committee_id'] ?? 0);
$run  = isset($_GET['generate']);
$error = null;
if ($run && (!valid_date($from) || !valid_date($to) || $from > $to)) { $error = 'Choose a valid period (the start date must not be after the end date).'; $run = false; }
if (!$seeAll) { $cid = (int)($user['committee_id'] ?? 0); }       // officers: their own committee only
if ($seeAll && $cid > 0 && !in_array($cid, array_map('intval', array_column($committees, 'id')), true)) { $cid = 0; }

$rows = []; $extra = []; $acc = [];
if ($run) {
    if ($type === 'accomplishment') {
        // Everything the committee actually got done in the period (committee rule: officers see their own committee only).
        $today = date('Y-m-d');
        $c = $cid > 0 ? ' AND a.committee_id = :c' : '';
        $p = [':f' => $from, ':t' => $to < $today ? $to : $today]; if ($cid > 0) { $p[':c'] = $cid; }
        $s = $pdo->prepare('SELECT a.title, a.activity_date, a.venue, k.name AS committee FROM activities a JOIN committees k ON k.id = a.committee_id
                             WHERE a.activity_date >= :f AND a.activity_date <= :t' . $c . ' ORDER BY a.activity_date');
        $s->execute($p); $acc['activities'] = $s->fetchAll();

        $p = [':f' => $from, ':t' => $to]; if ($cid > 0) { $p[':c'] = $cid; }
        $s = $pdo->prepare("SELECT t.title, DATE(t.status_changed_at) AS done_on, u.full_name FROM tasks t JOIN users u ON u.id = t.assigned_to
                             WHERE t.status = 'Done' AND DATE(t.status_changed_at) >= :f AND DATE(t.status_changed_at) <= :t"
                             . ($cid > 0 ? ' AND u.committee_id = :c' : '') . ' ORDER BY t.status_changed_at');
        $s->execute($p); $acc['tasks'] = $s->fetchAll();

        $s = $pdo->prepare("SELECT d.title, d.category, DATE(d.status_changed_at) AS approved_on, k.name AS committee FROM documents d JOIN committees k ON k.id = d.committee_id
                             WHERE d.status = 'Approved' AND DATE(d.status_changed_at) >= :f AND DATE(d.status_changed_at) <= :t"
                             . ($cid > 0 ? ' AND d.committee_id = :c' : '') . ' ORDER BY d.status_changed_at');
        $s->execute($p); $acc['documents'] = $s->fetchAll();

        $s = $pdo->prepare('SELECT COUNT(*) FROM attendance_records r WHERE r.record_date >= :f AND r.record_date <= :t' . ($cid > 0 ? ' AND r.committee_id = :c' : ''));
        $s->execute($p); $acc['meetings'] = (int)$s->fetchColumn();

        // Student requests resolved (privacy: counts only, no names). Not for executives; officers see only their own.
        $acc['requests'] = null;
        if (!is_exec($user)) {
            $q = "SELECT r.status, COUNT(*) AS n FROM requests r WHERE r.status IN ('Approved','Declined','Completed')
                     AND DATE(r.status_changed_at) >= :f AND DATE(r.status_changed_at) <= :t";
            $p2 = [':f' => $from, ':t' => $to];
            if ($user['role'] !== 'admin') { $q .= ' AND r.assigned_to = :me'; $p2[':me'] = $user['id']; }
            $s = $pdo->prepare($q . ' GROUP BY r.status'); $s->execute($p2);
            $acc['requests'] = array_column($s->fetchAll(), 'n', 'status');
        }
    } elseif ($type === 'activity') {
        $sql = 'SELECT a.title, a.activity_date, a.venue, a.budget, c.name AS committee FROM activities a JOIN committees c ON c.id = a.committee_id
                 WHERE a.activity_date >= :f AND a.activity_date <= :t';
        $p = [':f' => $from, ':t' => $to];
        if ($cid > 0) { $sql .= ' AND a.committee_id = :c'; $p[':c'] = $cid; }
        $s = $pdo->prepare($sql . ' ORDER BY a.activity_date'); $s->execute($p); $rows = $s->fetchAll();
    } elseif ($type === 'attendance') {
        $sql = 'SELECT r.id, r.record_date, r.meeting_title, a.title AS activity_title,
                       (SELECT COUNT(*) FROM attendance_entries e WHERE e.record_id = r.id) AS present
                  FROM attendance_records r LEFT JOIN activities a ON a.id = r.activity_id
                 WHERE r.record_date >= :f AND r.record_date <= :t';
        $p = [':f' => $from, ':t' => $to];
        if ($cid > 0) { $sql .= ' AND r.committee_id = :c'; $p[':c'] = $cid; }
        $s = $pdo->prepare($sql . ' ORDER BY r.record_date'); $s->execute($p); $rows = $s->fetchAll();
        if ($rows) {
            $ids = implode(',', array_map('intval', array_column($rows, 'id')));
            $extra = $pdo->query("SELECT u.full_name, COUNT(*) AS times FROM attendance_entries e JOIN users u ON u.id = e.user_id
                                   WHERE e.record_id IN ($ids) GROUP BY u.id, u.full_name ORDER BY times DESC, u.full_name")->fetchAll();
        }
    } else {
        $sql = 'SELECT f.entry_date, f.entry_type, f.amount, f.description FROM financial_records f WHERE f.entry_date >= :f AND f.entry_date <= :t';
        $p = [':f' => $from, ':t' => $to];
        $s = $pdo->prepare($sql . ' ORDER BY f.entry_date'); $s->execute($p); $rows = $s->fetchAll();
    }
    log_activity($pdo, (int)$user['id'], 'REPORT', $types[$type] . ' ' . $from . ' to ' . $to);
}

$pageTitle = 'Reports';
require __DIR__ . '/includes/header.php';
?>

<main class="page">
    <?php render_flash(); ?>
    <h1>Reports</h1>
    <?php if (is_exec($user)): ?><p class="exec-note">View-only role: you can generate and read every report.</p><?php endif; ?>
    <?php if ($error): ?><p class="message error" role="alert"><?= e($error) ?></p><?php endif; ?>

    <form method="get" class="filters no-print">
        <input type="hidden" name="generate" value="1">
        <div><label for="type">Report</label>
            <select id="type" name="type"><?php foreach ($types as $k => $label): ?><option value="<?= e($k) ?>" <?= $k === $type ? 'selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?></select></div>
        <div><label for="from">From</label><input type="date" id="from" name="from" value="<?= e($from) ?>" required></div>
        <div><label for="to">To</label><input type="date" id="to" name="to" value="<?= e($to) ?>" required></div>
        <?php if ($seeAll): ?>
        <div><label for="committee_id">Committee</label>
            <select id="committee_id" name="committee_id"><option value="0">All committees</option>
                <?php foreach ($committees as $c): ?><option value="<?= e($c['id']) ?>" <?= (int)$c['id'] === $cid ? 'selected' : '' ?>><?= e($c['name']) ?></option><?php endforeach; ?>
            </select></div>
        <?php endif; ?>
        <div class="filter-buttons"><button type="submit" class="btn-small">Generate</button></div>
    </form>

    <?php if ($run): ?>
    <section class="report-box" id="report" aria-labelledby="rep-title">
        <h2 id="rep-title"><?= e($types[$type]) ?>: <?= e($from) ?> to <?= e($to) ?></h2>
        <?php if (!$seeAll): ?><p class="note">Committee: <?= e($user['committee'] ?? '—') ?></p>
        <?php elseif ($cid > 0): foreach ($committees as $c) { if ((int)$c['id'] === $cid) { echo '<p class="note">Committee: ' . e($c['name']) . '</p>'; } } endif; ?>

        <?php if ($type === 'accomplishment'): ?>
            <?php $reqTotal = $acc['requests'] ? array_sum($acc['requests']) : 0; ?>
            <div class="stats">
                <div class="stat"><strong><?= count($acc['activities']) ?></strong><span>Activities held</span></div>
                <div class="stat"><strong><?= count($acc['tasks']) ?></strong><span>Tasks completed</span></div>
                <div class="stat"><strong><?= count($acc['documents']) ?></strong><span>Documents approved</span></div>
                <div class="stat"><strong><?= $acc['meetings'] ?></strong><span>Meetings / attendance records</span></div>
                <?php if ($acc['requests'] !== null): ?><div class="stat"><strong><?= $reqTotal ?></strong><span>Student requests resolved</span></div><?php endif; ?>
            </div>
            <?php if (!$acc['activities'] && !$acc['tasks'] && !$acc['documents'] && !$acc['meetings'] && !$reqTotal): ?>
                <p class="empty">No accomplishments recorded for this period.</p>
            <?php endif; ?>
            <?php if ($acc['activities']): ?><h3 style="margin:14px 0 6px">Activities held</h3>
            <div class="table-wrap"><table><thead><tr><th>Date</th><th>Activity</th><th>Committee</th><th>Venue</th></tr></thead><tbody>
            <?php foreach ($acc['activities'] as $a): ?><tr><td data-label="Date"><?= e($a['activity_date']) ?></td><td data-label="Activity"><?= e($a['title']) ?></td><td data-label="Committee"><?= e($a['committee']) ?></td><td data-label="Venue"><?= e($a['venue'] ?: '—') ?></td></tr><?php endforeach; ?>
            </tbody></table></div><?php endif; ?>
            <?php if ($acc['tasks']): ?><h3 style="margin:14px 0 6px">Tasks completed</h3>
            <div class="table-wrap"><table><thead><tr><th>Completed on</th><th>Task</th><th>Done by</th></tr></thead><tbody>
            <?php foreach ($acc['tasks'] as $a): ?><tr><td data-label="Completed on"><?= e($a['done_on']) ?></td><td data-label="Task"><?= e($a['title']) ?></td><td data-label="Done by"><?= e($a['full_name']) ?></td></tr><?php endforeach; ?>
            </tbody></table></div><?php endif; ?>
            <?php if ($acc['documents']): ?><h3 style="margin:14px 0 6px">Documents approved</h3>
            <div class="table-wrap"><table><thead><tr><th>Approved on</th><th>Document</th><th>Category</th><th>Committee</th></tr></thead><tbody>
            <?php foreach ($acc['documents'] as $a): ?><tr><td data-label="Approved on"><?= e($a['approved_on']) ?></td><td data-label="Document"><?= e($a['title']) ?></td><td data-label="Category"><?= e($a['category']) ?></td><td data-label="Committee"><?= e($a['committee']) ?></td></tr><?php endforeach; ?>
            </tbody></table></div><?php endif; ?>
            <?php if ($reqTotal): ?><h3 style="margin:14px 0 6px">Student requests resolved</h3>
            <div class="table-wrap"><table><thead><tr><th>Outcome</th><th>Count</th></tr></thead><tbody>
            <?php foreach ($acc['requests'] as $st => $n): ?><tr><td data-label="Outcome"><?= e($st) ?></td><td data-label="Count"><?= (int)$n ?></td></tr><?php endforeach; ?>
            </tbody></table></div><?php endif; ?>
        <?php elseif (!$rows): ?>
            <p class="empty">No records found for this period.</p>
        <?php elseif ($type === 'activity'): ?>
            <?php $sum = 0; ?>
            <div class="table-wrap"><table><thead><tr><th>Date</th><th>Activity</th><th>Committee</th><th>Venue</th><th>Budget (PHP)</th></tr></thead><tbody>
            <?php foreach ($rows as $r): $sum += $r['budget']; ?>
                <tr><td data-label="Date"><?= e($r['activity_date']) ?></td><td data-label="Activity"><?= e($r['title']) ?></td><td data-label="Committee"><?= e($r['committee']) ?></td><td data-label="Venue"><?= e($r['venue'] ?: '—') ?></td><td data-label="Budget"><?= money($r['budget']) ?></td></tr>
            <?php endforeach; ?>
            <tr class="total-row"><th colspan="4">Total: <?= count($rows) ?> activities</th><th><?= money($sum) ?></th></tr></tbody></table></div>
        <?php elseif ($type === 'attendance'): ?>
            <?php $sum = 0; ?>
            <div class="table-wrap"><table><thead><tr><th>Date</th><th>Activity / meeting</th><th>Present</th></tr></thead><tbody>
            <?php foreach ($rows as $r): $sum += $r['present']; ?>
                <tr><td data-label="Date"><?= e($r['record_date']) ?></td><td data-label="Activity / meeting"><?= e($r['activity_title'] ?? $r['meeting_title']) ?></td><td data-label="Present"><?= (int)$r['present'] ?></td></tr>
            <?php endforeach; ?>
            <tr class="total-row"><th colspan="2">Total: <?= count($rows) ?> records</th><th><?= $sum ?> attendances</th></tr></tbody></table></div>
            <h3 style="margin:14px 0 6px">Attendance per person</h3>
            <div class="table-wrap"><table><thead><tr><th>Name</th><th>Times present</th></tr></thead><tbody>
            <?php foreach ($extra as $x): ?><tr><td data-label="Name"><?= e($x['full_name']) ?></td><td data-label="Times present"><?= (int)$x['times'] ?></td></tr><?php endforeach; ?>
            </tbody></table></div>
        <?php else: ?>
            <?php $inc = $exp = 0; ?>
            <div class="table-wrap"><table><thead><tr><th>Date</th><th>Type</th><th>Description</th><th>Amount (PHP)</th></tr></thead><tbody>
            <?php foreach ($rows as $r): if ($r['entry_type'] === 'Income') { $inc += $r['amount']; } else { $exp += $r['amount']; } ?>
                <tr><td data-label="Date"><?= e($r['entry_date']) ?></td><td data-label="Type"><?= e($r['entry_type']) ?></td><td data-label="Description"><?= e($r['description'] ?: '—') ?></td><td data-label="Amount"><?= money($r['amount']) ?></td></tr>
            <?php endforeach; ?>
            <tr class="total-row"><th colspan="3">Total income</th><th><?= money($inc) ?></th></tr>
            <tr class="total-row"><th colspan="3">Total expenses</th><th><?= money($exp) ?></th></tr>
            <tr class="total-row"><th colspan="3">Balance</th><th><?= money($inc - $exp) ?></th></tr></tbody></table></div>
        <?php endif; ?>
        <p class="no-print"><button type="button" class="btn-small" data-print>Print / Save as PDF</button></p>
    </section>
    <?php endif; ?>
</main>

<?php require __DIR__ . '/includes/footer.php'; ?>
