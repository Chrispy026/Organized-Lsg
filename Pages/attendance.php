<?php
/*
 * attendance.php – record who attended an activity or meeting (FR-023) and see past records.
 * Officers see the records of their own committee; admins and executives see all (executives view-only).
 */
require __DIR__ . '/includes/config.php';
require __DIR__ . '/includes/auth.php';
require __DIR__ . '/includes/planner.php';

$user   = require_login($pdo);
$isAll  = in_array($user['role'], ['admin', 'executive'], true);
$people = $pdo->query("SELECT id, full_name FROM users WHERE status = 'active' AND role IN ('officer','admin') ORDER BY full_name")->fetchAll();
$activities = $pdo->query('SELECT id, title, activity_date FROM activities ORDER BY activity_date DESC LIMIT 100')->fetchAll();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_editor($user);
    csrf_check();
    $actId = (int)($_POST['activity_id'] ?? 0);
    $meet  = trim($_POST['meeting_title'] ?? '');
    $date  = $_POST['record_date'] ?? '';
    $att   = array_map('intval', (array)($_POST['attendees'] ?? []));
    $validIds = array_map('intval', array_column($people, 'id'));
    $att   = array_values(array_unique(array_intersect($att, $validIds)));     // keep only real people

    $title = $meet;
    if ($actId > 0) {
        $s = $pdo->prepare('SELECT title FROM activities WHERE id = :id');
        $s->execute([':id' => $actId]);
        $found = $s->fetchColumn();
        if ($found === false) { $actId = 0; } else { $title = $found; }
    }
    if ($actId === 0 && $meet === '')  { flash('error', 'Choose an activity or type the meeting name.'); }
    elseif (mb_strlen($meet) > 150)    { flash('error', 'The meeting name is too long.'); }
    elseif (!valid_date($date))        { flash('error', 'Choose a valid date.'); }
    elseif (!$att)                     { flash('error', 'Tick at least one attendee.'); }
    else {
        try {
            $pdo->beginTransaction();
            $pdo->prepare('INSERT INTO attendance_records (activity_id, meeting_title, record_date, committee_id, recorded_by) VALUES (:a,:m,:d,:c,:u)')
                ->execute([':a' => $actId ?: null, ':m' => $actId ? '' : $meet, ':d' => $date, ':c' => $user['committee_id'], ':u' => $user['id']]);
            $rid = (int)$pdo->lastInsertId();
            $ins = $pdo->prepare('INSERT INTO attendance_entries (record_id, user_id) VALUES (:r,:u)');
            foreach ($att as $uid) { $ins->execute([':r' => $rid, ':u' => $uid]); }
            $pdo->commit();
            log_activity($pdo, (int)$user['id'], 'ATTENDANCE', $title . ' (' . count($att) . ' present)');
            flash('success', 'Attendance saved for "' . $title . '" (' . count($att) . ' present).');
        } catch (Throwable $e) {
            $pdo->rollBack();
            flash('error', 'Could not save the attendance. Please try again.');
        }
    }
    redirect('attendance.php');
}

// Past records (officers: own committee only)
$sql = 'SELECT r.id, r.record_date, r.meeting_title, a.title AS activity_title, c.name AS committee, u.full_name AS recorder
          FROM attendance_records r
          LEFT JOIN activities a ON a.id = r.activity_id
          LEFT JOIN committees c ON c.id = r.committee_id
          JOIN users u ON u.id = r.recorded_by';
$params = [];
if (!$isAll) { $sql .= ' WHERE r.committee_id = :c'; $params[':c'] = $user['committee_id'] ?? 0; }
$stmt = $pdo->prepare($sql . ' ORDER BY r.record_date DESC, r.id DESC LIMIT 50');
$stmt->execute($params);
$records = $stmt->fetchAll();
$names = [];                                    // record id -> list of attendee names
if ($records) {
    $ids = implode(',', array_map('intval', array_column($records, 'id')));       // ints only, safe to paste
    foreach ($pdo->query("SELECT e.record_id, u.full_name FROM attendance_entries e JOIN users u ON u.id = e.user_id WHERE e.record_id IN ($ids) ORDER BY u.full_name") as $row) {
        $names[$row['record_id']][] = $row['full_name'];
    }
}

$pageTitle = 'Attendance';
require __DIR__ . '/includes/header.php';
?>

<main class="page">
    <?php render_flash(); ?>
    <h1>Attendance</h1>
    <?php if (is_exec($user)): ?><p class="exec-note">View-only role: you can see attendance records but not add them.</p><?php endif; ?>

    <?php if (is_editor($user)): ?>
    <section class="create-box" aria-labelledby="att-title">
        <h2 id="att-title">Record attendance</h2>
        <form method="post">
            <?= csrf_field() ?>
            <div class="form-grid">
                <div><label for="activity_id">Activity (from the calendar)</label>
                    <select id="activity_id" name="activity_id"><option value="0">— none / a meeting —</option>
                        <?php foreach ($activities as $a): ?><option value="<?= e($a['id']) ?>"><?= e($a['title']) ?> (<?= e($a['activity_date']) ?>)</option><?php endforeach; ?>
                    </select></div>
                <div><label for="meeting_title">…or meeting name</label><input type="text" id="meeting_title" name="meeting_title" maxlength="150" placeholder="e.g. Weekly committee meeting"></div>
                <div><label for="record_date">Date</label><input type="date" id="record_date" name="record_date" value="<?= e(date('Y-m-d')) ?>" required></div>
            </div>
            <fieldset style="border:0;margin:10px 0 0"><legend><strong>Present</strong></legend>
                <ul class="checklist">
                    <?php foreach ($people as $p): ?>
                        <li><label><input type="checkbox" name="attendees[]" value="<?= e($p['id']) ?>"> <?= e($p['full_name']) ?></label></li>
                    <?php endforeach; ?>
                </ul>
            </fieldset>
            <button type="submit">Save attendance</button>
        </form>
    </section>
    <?php endif; ?>

    <h2 class="section">Past records</h2>
    <?php if (!$records): ?>
        <p class="empty">No attendance recorded yet.</p>
    <?php else: ?>
    <div class="table-wrap">
        <table>
            <thead><tr><th>Date</th><th>Activity / meeting</th><th>Committee</th><th>Present</th><th>Recorded by</th></tr></thead>
            <tbody>
            <?php foreach ($records as $r): ?>
                <?php $list = $names[$r['id']] ?? []; ?>
                <tr>
                    <td data-label="Date"><?= e($r['record_date']) ?></td>
                    <td data-label="Activity / meeting"><?= e($r['activity_title'] ?? $r['meeting_title']) ?></td>
                    <td data-label="Committee"><?= e($r['committee'] ?? '—') ?></td>
                    <td data-label="Present"><details><summary><?= count($list) ?> present</summary><?= e(implode(', ', $list)) ?></details></td>
                    <td data-label="Recorded by"><?= e($r['recorder']) ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php endif; ?>
</main>

<?php require __DIR__ . '/includes/footer.php'; ?>
