<?php

declare(strict_types=1);
use core\session\manager;

if (PHP_SAPI !== 'cli') {
    exit(1);
}
$base = dirname(__DIR__, 2).'/.tools/moodle-build';
$path = $base.'/moodle';
if (($argv[1] ?? '') === 'install') {
    // Supply credentials inside this process, never via the shell command line.
    $_SERVER['argv'] = [
        $path.'/admin/cli/install_database.php', '--agree-license', '--adminuser=admin',
        '--adminpass='.trim(file_get_contents($base.'/admin-key')), '--adminemail=admin@example.test',
        '--fullname=LMS2 Practice Institute', '--shortname=LMS2 Practice',
    ];
    require $path.'/admin/cli/install_database.php';
    exit;
}

define('CLI_SCRIPT', true);
require $path.'/config.php';
require_once $CFG->dirroot.'/course/lib.php';
manager::set_user(get_admin());
$category = core_course_category::get_default();
$codes = array_column(get_courses($category->id), 'shortname');
foreach (['LMS2-WEB' => 'Web Development Fundamentals', 'LMS2-DIT' => 'Diploma in Information Technology'] as $code => $title) {
    if (! in_array($code, $codes, true)) {
        create_course((object) [
            'shortname' => $code, 'fullname' => $title, 'category' => $category->id,
            'summary' => 'Local practice course for instructor and learner testing.',
            'enablecompletion' => 1, 'visible' => 1,
        ]);
    }
}
foreach (get_courses($category->id) as $course) {
    if (in_array($course->shortname, ['LMS2-WEB', 'LMS2-DIT'], true)) {
        echo $course->shortname.' '.$course->id.PHP_EOL;
    }
}
