<?php
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$file = __DIR__ . '/wordpress' . $path;
if ($path !== '/' && is_file($file) && substr($file, -4) !== '.php') return false;
if (is_file($file) && substr($file, -4) === '.php') { chdir(dirname($file)); $_SERVER['SCRIPT_NAME'] = $path; require $file; return; }
$_SERVER['SCRIPT_NAME'] = '/index.php';
chdir(__DIR__ . '/wordpress');
require __DIR__ . '/wordpress/index.php';
