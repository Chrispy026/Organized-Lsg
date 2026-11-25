<?php
/*
 * activity_form.php – create / edit an activity planning record (FR-018). Executives see it read-only.
 *   activity_form.php          -> new activity
 *   activity_form.php?id=5     -> view or edit activity 5
 */
require __DIR__ . '/includes/config.php';
require __DIR__ . '/includes/auth.php';
require __DIR__ . '/includes/planner.php';

$user = require_login($pdo);
$id   = (int)($_GET['id'] ?? 0);
$act  = null;
if ($id > 0) {
    $stmt = $pdo->prepare('SELECT * FROM activities WHERE id = :id');
    $stmt->execute([':id' => $id]);
    $act = $stmt->fetch();
    if (!$act) { deny_page($user, 'That activity does not exist.'); }
}
$committees = $pdo->query('SELECT id, name FROM committees ORDER BY name')->fetchAll();

// May this user change it? New: any officer/admin. Existing: admin, its creator, or an officer of the committee in charge.
$canEdit = is_editor($user) && ($act === null || $user['role'] === 'admin'
        || (int)$act['created_by'] === (int)$user['id']
        || ((int)$act['committee_id'] === (int)($user['committee_id'] ?? 0)));

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_editor($user);
    csrf_check();
    if (!$canEdit) { deny_page($user, 'You can only edit activities of your own committee.'); }

    $title = trim($_POST['title'] ?? '');       $obj   = trim($_POST['objectives'] ?? '');
    $date  = $_POST['activity_date'] ?? '';     $time  = $_POST['start_time'] ?? '';
    $venue = trim($_POST['venue'] ?? '');       $cid   = (int)($_POST['committee_id'] ?? 0);
    $budget = ($_POST['budget'] ?? '') === '' ? '0' : $_POST['budget'];

    $validCommittee = in_array($cid, array_map('intval', array_column($committees, 'id')), true);
    $err = null;
    if ($title === '' || mb_strlen($title) > 150)          { $err = 'Enter a title (max 150 characters).'; }
    elseif ($obj === '')                                   { $err = 'Enter the objectives.'; }
    elseif (!valid_date($date))                            { $err = 'Choose a valid date.'; }
    elseif ($time !== '' && !preg_match('/^\d{2}:\d{2}$/', $time)) { $err = 'Choose a valid time.'; }
    elseif (mb_strlen($venue) > 150)                       { $err = 'The venue is too long.'; }
    elseif (!$validCommittee)                              { $err = 'Choose the committee in charge.'; }
    elseif (!is_numeric($budget) || (float)$budget < 0)    { $err = 'The budget must be a number, 0 or more.'; }

    if ($err) {
        flash('error', $err);
        redirect('activity_form.php' . ($id ? '?id=' . $id : ''));
    }
    $params = [':t' => $title, ':o' => $obj, ':d' => $date, ':tm' => $time === '' ? null : $time,
               ':v' => $venue, ':c' => $cid, ':b' => (float)$budget];
    if ($act) {
        $params[':id'] = $id;
        $pdo->prepare('UPDATE activities SET title=:t, objectives=:o, activity_date=:d, start_time=:tm, venue=:v, committee_id=:c, budget=:b WHERE id=:id')->execute($params);
        log_activity($pdo, (int)$user['id'], 'EDIT_ACTIVITY', $title);
        flash('success', 'Activity saved.');
    } else {
        $params[':u'] = $user['id'];
        $pdo->prepare('INSERT INTO activities (title, objectives, activity_date, start_time, venue, committee_id, budget, created_by) VALUES (:t,:o,:d,:tm,:v,:c,:b,:u)')->execute($params);
        log_activity($pdo, (int)$user['id'], 'NEW_ACTIVITY', $title);
        flash('success', 'Activity added to the calendar.');
    }
    redirect('calendar.php?ym=' . substr($date, 0, 7));
}

$v = $act ?: ['title' => '', 'objectives' => '', 'activity_date' => '', 'start_time' => '', 'venue' => '',
              'committee_id' => $user['committee_id'] ?? 0, 'budget' => ''];
$ro = $canEdit ? '' : 'disabled';
$pageTitle = $act ? 'Activity' : 'New activity';
require __DIR__ . '/includes/header.php';
?>

<main class="page narrow">
    <?php render_flash(); ?>
    <p class="back"><a href="calendar.php">&laquo; Back to calendar</a></p>
    <h1><?= $act ? 'Activity planning record' : 'New activity' ?></h1>
    <?php if (!$canEdit && $act): ?><p class="exec-note">You can view this activity but not change it.</p><?php endif; ?>

    <form method="post">
        <?= csrf_field() ?>
        <div class="form-grid">
            <div class="full"><label for="title">Title</label><input type="text" id="title" name="title" maxlength="150" value="<?= e($v['title']) ?>" <?= $ro ?> required></div>
            <div class="full"><label for="objectives">Objectives</label><textarea id="objectives" name="objectives" <?= $ro ?> required><?= e($v['objectives']) ?></textarea></div>
            <div><label for="activity_date">Date</label><input type="date" id="activity_date" name="activity_date" value="<?= e($v['activity_date']) ?>" <?= $ro ?> required></div>
            <div><label for="start_time">Time</label><input type="time" id="start_time" name="start_time" value="<?= e(substr((string)$v['start_time'], 0, 5)) ?>" <?= $ro ?>></div>
            <div><label for="venue">Venue</label><input type="text" id="venue" name="venue" maxlength="150" value="<?= e($v['venue']) ?>" <?= $ro ?>></div>
            <div><label for="committee_id">Committee in charge</label>
                <select id="committee_id" name="committee_id" <?= $ro ?> required>
                    <option value="">Select</option>
                    <?php foreach ($committees as $c): ?>
                        <option value="<?= e($c['id']) ?>" <?= (int)$c['id'] === (int)$v['committee_id'] ? 'selected' : '' ?>><?= e($c['name']) ?></option>
                    <?php endforeach; ?>
                </select></div>
            <div><label for="budget">Budget (PHP)</label><input type="number" id="budget" name="budget" min="0" step="0.01" value="<?= e($v['budget']) ?>" <?= $ro ?>></div>
        </div>
        <?php if ($canEdit): ?><p><button type="submit">Save activity</button></p><?php endif; ?>
    </form>
</main>

<?php require __DIR__ . '/includes/footer.php'; ?>
