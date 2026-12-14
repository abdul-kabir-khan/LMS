<?php

declare(strict_types=1);

use core\user;

if (PHP_SAPI !== 'cli' || ! defined('CLI_SCRIPT') || $CFG->wwwroot !== 'http://localhost:8093') {
    exit(1);
}

require_once $CFG->dirroot.'/course/modlib.php';
require_once $CFG->libdir.'/resourcelib.php';
require_once $CFG->libdir.'/completionlib.php';

function practice_user(string $name): int
{
    global $CFG;
    $file = dirname(__DIR__, 2).'/.tools/moodle-build/'.$name.'-key';
    $account = user::get_user_by_username($name);
    if ($account) {
        if ($account->idnumber !== 'lms2-practice-'.$name || ! is_file($file)) {
            throw new RuntimeException('Existing practice account or key does not match. Check the local setup.');
        }

        return (int) $account->id;
    }
    if (! is_file($file)) {
        $key = 'Study!9'.bin2hex(random_bytes(24));
        if (file_put_contents($file, $key, LOCK_EX) !== strlen($key)) {
            throw new RuntimeException('Cannot save practice password.');
        }
    }

    return user::create_user((object) [
        'username' => $name, 'idnumber' => 'lms2-practice-'.$name,
        'firstname' => 'Practice', 'lastname' => ucfirst($name),
        'email' => $name.'@example.test', 'auth' => 'manual', 'confirmed' => 1,
        'mnethostid' => $CFG->mnet_localhost_id, 'password' => trim(file_get_contents($file)),
    ]);
}

function practice_page(stdClass $course, string $title, string $content): void
{
    $code = $course->shortname.'-exercise';
    foreach (get_fast_modinfo($course)->get_instances_of('page') as $page) {
        if ($page->idnumber === $code) {
            return;
        }
    }
    [, , , , $data] = prepare_new_moduleinfo_data($course, 'page', 0);
    $data->name = $title;
    $data->cmidnumber = $code;
    $data->intro = '';
    $data->introformat = FORMAT_HTML;
    $data->display = RESOURCELIB_DISPLAY_AUTO;
    $data->printintro = 0;
    $data->printlastmodified = 0;
    $data->contentformat = FORMAT_HTML;
    $data->content = $content;
    $data->completion = COMPLETION_TRACKING_AUTOMATIC;
    $data->completionview = COMPLETION_VIEW_REQUIRED;
    add_moduleinfo($data, $course);
}

$lessons = [
    'LMS2-WEB' => [
        'Build your first web page',
        '<p>HTML uses tags to describe the structure of a page. A heading names the topic. A paragraph adds detail.</p>
        <ol><li>Open a plain text editor. Copy the three lines below.</li>
        <li>Replace the heading with your course title and the paragraph with one learning goal.</li>
        <li>Save the file as index.html and open it in a browser.</li></ol>
        <pre>&lt;!doctype html&gt;
&lt;h1&gt;My course&lt;/h1&gt;
&lt;p&gt;I will build a class timetable.&lt;/p&gt;</pre>
        <p><strong>Check your work</strong> · The browser should show a large heading followed by your goal. Change the heading, save, and refresh.</p>',
    ],
    'LMS2-DIT' => [
        'Calculate a weekly total in a spreadsheet',
        '<p>A formula can update a total as the values change. Try this in a blank spreadsheet.</p>
        <ol><li>Type Monday, Tuesday and Wednesday in cells A1 to A3.</li>
        <li>Enter 20, 30 and 40 in B1 to B3 for minutes spent practising.</li>
        <li>In B4 enter <code>=SUM(B1:B3)</code> and press Enter. The total should be 90.</li>
        <li>Change Tuesday to 45 minutes.</li></ol>
        <p><strong>Check your work</strong> · The total should change to 105. Explain why a typed total would need a manual correction.</p>',
    ],
];

$participants = [];
foreach (['learner' => 'student', 'instructor' => 'editingteacher'] as $name => $role) {
    $roles = get_archetype_roles($role);
    $selected = array_filter($roles, fn ($item) => $item->shortname === $role);
    if (count($selected) !== 1) {
        throw new RuntimeException('Missing standard practice role '.$role);
    }
    $participants[practice_user($name)] = reset($selected)->id;
}

foreach (get_courses($category->id) as $course) {
    if (! isset($lessons[$course->shortname])) {
        continue;
    }
    $instances = array_filter(enrol_get_instances($course->id, true), fn ($item) => $item->enrol === 'manual');
    if (count($instances) !== 1) {
        throw new RuntimeException('Expected one manual enrolment method for '.$course->shortname);
    }
    $context = context_course::instance($course->id);
    foreach ($participants as $id => $roleid) {
        // Preserve deliberate suspensions on subsequent setup runs.
        if (! is_enrolled($context, $id, '', false)) {
            enrol_get_plugin('manual')->enrol_user(reset($instances), $id, $roleid);
        }
    }
    practice_page($course, ...$lessons[$course->shortname]);
    echo $course->shortname.' '.$course->id.PHP_EOL;
    unset($lessons[$course->shortname]);
}
if ($lessons) {
    throw new RuntimeException('Practice courses missing from the default category.');
}
