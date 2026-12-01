<?php
/*
 * calendar.php – month calendar of activities and task due dates (FR-017) with an "Upcoming" side
 * panel that highlights what is due soon (FR-021).
 */
require __DIR__ . '/includes/config.php';
require __DIR__ . '/includes/auth.php';
require __DIR__ . '/includes/planner.php';

$user   = require_login($pdo);
$canAdd = is_editor($user);

// Which month? calendar.php?ym=2026-11  (anything invalid = this month)
$ym = $_GET['ym'] ?? date('Y-m');
if (!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $ym)) { $ym = date('Y-m'); }
$first    = strtotime($ym . '-01');
$daysIn   = (int)date('t', $first);
$startDow = (int)date('w', $first);                 // 0 = Sunday
$prev     = date('Y-m', strtotime('-1 month', $first));
$next     = date('Y-m', strtotime('+1 month', $first));
$from     = $ym . '-01';
$to       = $ym . '-' . sprintf('%02d', $daysIn);

// Activities of this month, grouped by day number.
$byDay = [];
$stmt = $pdo->prepare(
    'SELECT a.id, a.title, a.activity_date, a.start_time, c.name AS committee
       FROM activities a JOIN committees c ON c.id = a.committee_id
      WHERE a.activity_date >= :f AND a.activity_date <= :t ORDER BY a.start_time'
);
$stmt->execute([':f' => $from, ':t' => $to]);
foreach ($stmt->fetchAll() as $a) {
    $byDay[(int)substr($a['activity_date'], 8, 2)][] = ['kind' => 'activity', 'id' => $a['id'], 'text' => $a['title']];
}
// Task due dates (only the ones that involve me; admins/executives see all).
$sql = "SELECT t.id, t.title, t.due_date FROM tasks t WHERE t.status <> 'Done' AND t.due_date >= :f AND t.due_date <= :t";
$params = [':f' => $from, ':t' => $to];
if (!in_array($user['role'], ['admin', 'executive'], true)) {
    $sql .= ' AND (t.assigned_to = :m1 OR t.assigned_by = :m2)';
    $params[':m1'] = $params[':m2'] = $user['id'];
}
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
foreach ($stmt->fetchAll() as $t) {
    $byDay[(int)substr($t['due_date'], 8, 2)][] = ['kind' => 'task', 'id' => $t['id'], 'text' => 'Due: ' . $t['title']];
}

$upcoming  = upcoming_items($pdo, $user, 14);
$pageTitle = 'Calendar';
require __DIR__ . '/includes/header.php';
?>

<main class="page">
    <?php render_flash(); ?>
    <div class="page-head">
        <h1>Activity Calendar</h1>
        <?php if ($canAdd): ?><a class="button-link" href="activity_form.php">+ New activity</a><?php endif; ?>
    </div>
    <?php if (is_exec($user)): ?><p class="exec-note">View-only role: you can follow every activity and task but not change them.</p><?php endif; ?>

    <div class="cal-layout">
        <section aria-label="Month calendar">
            <div class="cal-nav">
                <a class="button-link btn-light" href="calendar.php?ym=<?= e($prev) ?>">&laquo; Prev</a>
                <h2><?= e(date('F Y', $first)) ?></h2>
                <a class="button-link btn-light" href="calendar.php?ym=<?= e($next) ?>">Next &raquo;</a>
            </div>
            <div class="cal-grid" role="grid">
                <?php foreach (['Sun','Mon','Tue','Wed','Thu','Fri','Sat'] as $d): ?><div class="cal-head"><?= $d ?></div><?php endforeach; ?>
                <?php for ($i = 0; $i < $startDow; $i++): ?><div class="cal-day blank-day"></div><?php endfor; ?>
                <?php for ($d = 1; $d <= $daysIn; $d++): ?>
                    <div class="cal-day <?= $ym . '-' . sprintf('%02d', $d) === date('Y-m-d') ? 'today' : '' ?>">
                        <span class="num"><?= $d ?></span>
                        <?php foreach ($byDay[$d] ?? [] as $ev): ?>
                            <a class="cal-ev <?= $ev['kind'] === 'task' ? 'task' : '' ?>"
                               href="<?= $ev['kind'] === 'task' ? 'tasks.php' : 'activity_form.php?id=' . (int)$ev['id'] ?>"><?= e($ev['text']) ?></a>
                        <?php endforeach; ?>
                    </div>
                <?php endfor; ?>
            </div>
            <p class="legend"><span style="background:#0b1f4b"></span>Activity <span style="background:#5b2a86"></span>Task due date <span style="background:#eaf4fb;border:2px solid #0b1f4b"></span>Today</p>
        </section>

        <aside class="panel" aria-labelledby="up-title">
            <h2 id="up-title">Upcoming (next 14 days)</h2>
            <?php if (!$upcoming): ?>
                <p class="panel-empty">Nothing coming up.</p>
            <?php else: ?>
                <ul class="feed">
                    <?php foreach ($upcoming as $it): ?>
                        <li><a href="<?= e($it['url']) ?>">
                            <span class="tag <?= e($it['labelClass']) ?>"><?= e($it['label']) ?></span>
                            <span><span class="feed-title"><?= e($it['title']) ?></span>
                                  <span class="feed-meta"><?= e($it['tag']) ?> · <?= e($it['meta']) ?></span></span>
                        </a></li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
            <p class="feed-meta">Red = due today, tomorrow or overdue. Amber = within 3 days.</p>
        </aside>
    </div>
</main>

<?php require __DIR__ . '/includes/footer.php'; ?>
