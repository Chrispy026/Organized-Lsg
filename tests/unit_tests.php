<?php
/*
 * tests/unit_tests.php – unit tests for OrganizED helper functions (Lab Worksheet 11).
 * Run from the project folder:   php tests/unit_tests.php
 * No database is needed. Expected values were written BEFORE the first run (see docs/testing/).
 * Each test cites the SRS requirement it checks.
 */
require __DIR__ . '/../includes/planner.php';
require __DIR__ . '/../includes/requests.php';
require __DIR__ . '/../includes/documents.php';

$pass = 0; $fail = 0;
function check(string $id, string $name, $actual, $expected): void
{
    global $pass, $fail;
    $ok = ($actual === $expected);
    $ok ? $pass++ : $fail++;
    echo ($ok ? 'PASS ' : 'FAIL ') . $id . ' ' . $name
       . ($ok ? '' : '  expected ' . var_export($expected, true) . ' got ' . var_export($actual, true)) . "\n";
}
$day = fn(int $n) => date('Y-m-d', strtotime("$n days"));

// TC-01  FR-021  due_label branches (Boundary Value Analysis around 1 and 3 days) + branch coverage of every return
check('TC-01a', 'due_label: yesterday -> Overdue 1d',   due_label($day(-1))[0], 'Overdue 1d');
check('TC-01b', 'due_label: today -> Today',            due_label($day(0))[0],  'Today');
check('TC-01c', 'due_label: +1 day -> Tomorrow (red)',  due_label($day(1)),     ['Tomorrow', 'tag-due']);
check('TC-01d', 'due_label: +2 days -> amber',          due_label($day(2)),     ['In 2 days', 'tag-soon']);
check('TC-01e', 'due_label: +3 days -> amber (edge)',   due_label($day(3)),     ['In 3 days', 'tag-soon']);
check('TC-01f', 'due_label: +4 days -> normal',         due_label($day(4)),     ['In 4 days', 'tag-ok']);

// TC-02  FR-018/FR-022  valid_date (Equivalence Partitioning)
check('TC-02a', 'valid_date: 2026-12-03 valid',         valid_date('2026-12-03'), true);
check('TC-02b', 'valid_date: 2026-02-30 invalid',       valid_date('2026-02-30'), false);
check('TC-02c', 'valid_date: 03/12/2026 wrong format',  valid_date('03/12/2026'), false);
check('TC-02d', 'valid_date: empty string invalid',     valid_date(''),           false);

// TC-03  FR-024  money formatting
check('TC-03a', 'money: 1234.5 -> 1,234.50',            money(1234.5), '1,234.50');
check('TC-03b', 'money: 0 -> 0.00',                     money(0),      '0.00');

// TC-04  FR-012 / priority rule  default_priority (EP: complaint vs other)
check('TC-04a', 'default_priority: complaint -> High',  default_priority('Complaint / Concern'), 'High');
check('TC-04b', 'default_priority: suggestion -> Normal', default_priority('Suggestion'), 'Normal');
check('TC-04c', 'default_priority: unknown text -> Normal', default_priority('zzz'), 'Normal');

// TC-05  FR-013  reference number format and uniqueness of a sample
$refs = []; $allOk = true;
for ($i = 0; $i < 500; $i++) { $r = new_reference(); $refs[$r] = true; if (!preg_match(REFERENCE_PATTERN, $r)) { $allOk = false; } }
check('TC-05a', 'new_reference: 500 values match LSG-YYYY-XXXXXX', $allOk, true);
check('TC-05b', 'new_reference: 500 values are all different',     count($refs), 500);

// TC-06  FR-013 / BR-006  fixed lists
check('TC-06a', 'REQUEST_STATUSES are the 5 agreed statuses', REQUEST_STATUSES, ['Submitted', 'In Review', 'Approved', 'Declined', 'Completed']);
check('TC-06b', 'request_status_class("In Review")',          request_status_class('In Review'), 'req-in-review');

// TC-07  FR-003 / NFR-001 / BR-001  can_access_document decision table (committee rule)
$doc = ['committee_id' => 1];
check('TC-07a', 'officer same committee -> allowed',   can_access_document(['role' => 'officer',   'committee_id' => 1],    $doc), true);
check('TC-07b', 'officer other committee -> denied',   can_access_document(['role' => 'officer',   'committee_id' => 2],    $doc), false);
check('TC-07c', 'officer with no committee -> denied', can_access_document(['role' => 'officer',   'committee_id' => null], $doc), false);
check('TC-07d', 'executive any committee -> allowed',  can_access_document(['role' => 'executive', 'committee_id' => null], $doc), true);

// TC-08  FR-004  upload limit and allowed types
check('TC-08a', 'MAX_UPLOAD_BYTES is 10 MB', MAX_UPLOAD_BYTES, 10 * 1024 * 1024);
check('TC-08b', 'php is not an allowed upload type', in_array('php', array_keys(ALLOWED_TYPES), true), false);
check('TC-08c', 'pdf is an allowed upload type',     in_array('pdf', array_keys(ALLOWED_TYPES), true), true);

echo "\n$pass passed, $fail failed\n";
exit($fail ? 1 : 0);
