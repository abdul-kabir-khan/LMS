<?php

declare(strict_types=1);

// Copied to the extracted Moodle directory, one level above the public root.
unset($CFG);
global $CFG;
$CFG = new stdClass;
$CFG->dbtype = 'pgsql';
$CFG->dblibrary = 'native';
$CFG->dbhost = '127.0.0.1';
$CFG->dbname = 'learning';
$CFG->dbuser = 'learning';
$CFG->dbpass = trim(file_get_contents(dirname(__DIR__).'/learning-key'));
$CFG->prefix = 'mdl_';
$CFG->dboptions = ['dbport' => '5443', 'dbpersist' => false, 'dbsocket' => false];
$CFG->wwwroot = 'http://localhost:8093';
$CFG->dataroot = str_replace('\\', '/', dirname(__DIR__)).'/data';
$CFG->sessioncookie = 'LMS2Learning';
$CFG->noemailever = true;
$CFG->updateautocheck = false;
$CFG->disableupdateautodeploy = true;
$CFG->disableonclickaddoninstall = true;
$CFG->registerauth = '';

require_once __DIR__.'/lib/setup.php';
