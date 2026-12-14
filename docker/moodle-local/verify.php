<?php

declare(strict_types=1);

use core\session\manager;
use core\user;

if (PHP_SAPI !== 'cli') {
    exit(1);
}
define('CLI_SCRIPT', true);
require dirname(__DIR__, 2).'/.tools/moodle-build/moodle/config.php';
require_once $CFG->dirroot.'/course/lib.php';
require_once $CFG->libdir.'/completionlib.php';
if ($CFG->wwwroot !== 'http://localhost:8093') {
    throw new RuntimeException('Use the isolated practice site.');
}
manager::set_user(get_admin());
$learner = user::get_user_by_username('learner');
$teacher = user::get_user_by_username('instructor');
if (! $learner || ! $teacher || is_siteadmin($learner) || is_siteadmin($teacher)) {
    throw new RuntimeException('Expected two non-administrator accounts.');
}

$expected = ['LMS2-WEB', 'LMS2-DIT'];
foreach (get_courses() as $course) {
    if (! in_array($course->shortname, $expected, true)) {
        continue;
    }
    $context = context_course::instance($course->id);
    if (! is_enrolled($context, $learner, '', true) || ! is_enrolled($context, $teacher, '', true)
        || has_capability('moodle/course:manageactivities', $context, $learner)
        || ! has_capability('moodle/course:manageactivities', $context, $teacher)) {
        throw new RuntimeException('Check enrolments and course roles in '.$course->shortname);
    }
    $pages = get_fast_modinfo($course, $learner->id)->get_instances_of('page');
    $matches = array_filter($pages, fn ($page) => $page->idnumber === $course->shortname.'-exercise');
    $exercise = reset($matches);
    $completion = new completion_info($course);
    if (count($matches) !== 1 || ! $exercise->uservisible
        || $completion->is_enabled($exercise) != COMPLETION_TRACKING_AUTOMATIC
        || ! $exercise->completionview) {
        throw new RuntimeException('Check exercise visibility, uniqueness and completion settings in '.$course->shortname);
    }
    $done = $completion->get_data($exercise, false, $learner->id)->completionstate == COMPLETION_COMPLETE;
    // Compare the external service contract with Moodle's activity record.
    $activities = core_completion_external::get_activities_completion_status($course->id, $learner->id);
    $grades = gradereport_user\external\user::get_grade_items((int) $course->id, (int) $learner->id);
    $byModule = array_column($activities['statuses'], null, 'cmid');
    $status = (array) ($byModule[$exercise->id] ?? []);
    if ($activities['warnings'] || $grades['warnings'] || (int) ($status['tracking'] ?? 0) !== 2
        || (int) ($status['state'] ?? -1) !== (int) $done
        || (int) ($grades['usergrades'][0]['userid'] ?? 0) !== (int) $learner->id) {
        throw new RuntimeException('Unexpected Moodle activity or grade response for '.$course->shortname);
    }
    echo $course->shortname.' roles and exercise verified. Learner viewed exercise: '.($done ? 'yes' : 'no').PHP_EOL;
    $expected = array_diff($expected, [$course->shortname]);
}
if ($expected) {
    throw new RuntimeException('Missing practice courses.');
}
