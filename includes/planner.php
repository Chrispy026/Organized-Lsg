<?php
/*
 * planner.php – shared settings and helpers for Calendar, Tasks, Attendance, Finance and Reports
 * (FR-017 to FR-026).
 */
date_default_timezone_set('Asia/Manila');     // so "today" means today in the Philippines

const TASK_STATUSES = ['Not Started', 'In Progress', 'Done'];     // FR-020

// "2026-11-28" -> [label, css class] for the reminder tags (FR-021: 3 days and 1 day before).
function due_label(string $date): array
{
    $days = (int)round((strtotime($date) - strtotime(date('Y-m-d'))) / 86400);
    if ($days < 0)   { return ['Overdue ' . abs($days) . 'd', 'tag-due']; }
    if ($days === 0) { return ['Today', 'tag-due']; }
    if ($days === 1) { return ['Tomorrow', 'tag-due']; }          // the "1 day before" reminder
    if ($days <= 3)  { return ['In ' . $days . ' days', 'tag-soon']; }   // the "3 days before" reminder
    return ['In ' . $days . ' days', 'tag-ok'];
}

function task_status_class(string $s): string { return 'task-' . strtolower(str_replace(' ', '-', $s)); }

// Valid date like 2026-11-28 ?
function valid_date(string $d): bool
{
    $x = DateTime::createFromFormat('Y-m-d', $d);
    return $x && $x->format('Y-m-d') === $d;
}

function money($n): string { return number_format((float)$n, 2); }

/*
 * "Upcoming" list for the dashboard and the calendar side panel: activities and open tasks in the
 * next $days days (plus overdue tasks). Everybody sees all activities; tasks are limited to the
 * ones that involve you (admins and executives see all tasks).
 * Returns rows: [date, tag, tagClass, title, meta, url]
 */
function upcoming_items(PDO $pdo, array $user, int $days = 14): array
{
    $today = date('Y-m-d');
    $until = date('Y-m-d', strtotime("+$days days"));
    $items = [];

    $stmt = $pdo->prepare(
        'SELECT a.id, a.title, a.activity_date, a.start_time, a.venue, c.name AS committee
           FROM activities a JOIN committees c ON c.id = a.committee_id
          WHERE a.activity_date >= :t AND a.activity_date <= :u
          ORDER BY a.activity_date, a.start_time'
    );
    $stmt->execute([':t' => $today, ':u' => $until]);
    foreach ($stmt->fetchAll() as $a) {
        [$label, $class] = due_label($a['activity_date']);
        $items[] = ['date' => $a['activity_date'], 'tag' => 'Activity', 'tagClass' => 'tag-document',
            'title' => $a['title'], 'label' => $label, 'labelClass' => $class,
            'meta' => $a['activity_date'] . ($a['start_time'] ? ' ' . substr($a['start_time'], 0, 5) : '') . ' · ' . $a['committee'] . ($a['venue'] !== '' ? ' · ' . $a['venue'] : ''),
            'url' => 'activity_form.php?id=' . (int)$a['id']];
    }

    $sql = "SELECT t.id, t.title, t.due_date, t.status, u.full_name AS assignee
              FROM tasks t JOIN users u ON u.id = t.assigned_to
             WHERE t.status <> 'Done' AND t.due_date <= :u";
    $params = [':u' => $until];
    if (!in_array($user['role'], ['admin', 'executive'], true)) {
        $sql .= ' AND (t.assigned_to = :me1 OR t.assigned_by = :me2)';
        $params[':me1'] = $params[':me2'] = $user['id'];
    }
    $stmt = $pdo->prepare($sql . ' ORDER BY t.due_date');
    $stmt->execute($params);
    foreach ($stmt->fetchAll() as $t) {
        [$label, $class] = due_label($t['due_date']);
        $items[] = ['date' => $t['due_date'], 'tag' => 'Task', 'tagClass' => 'tag-task',
            'title' => $t['title'], 'label' => $label, 'labelClass' => $class,
            'meta' => 'Due ' . $t['due_date'] . ' · ' . $t['assignee'] . ' · ' . $t['status'],
            'url' => 'tasks.php'];
    }

    usort($items, fn($x, $y) => strcmp($x['date'], $y['date']));    // soonest first
    return $items;
}
