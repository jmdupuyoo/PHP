<?php
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$file = __DIR__ . '/wordpress' . $path;
if ($path !== '/' && is_file($file) && substr($file, -4) !== '.php') {
    $types = array('json' => 'application/json', 'zip' => 'application/zip', 'css' => 'text/css', 'js' => 'application/javascript');
    $ext = pathinfo($file, PATHINFO_EXTENSION);
    header('Content-Type: ' . (isset($types[$ext]) ? $types[$ext] : 'application/octet-stream'));
    readfile($file);
    return true;
}
if (is_file($file) && substr($file, -4) === '.php') { chdir(dirname($file)); $_SERVER['SCRIPT_NAME'] = $path; require $file; return; }
$_SERVER['SCRIPT_NAME'] = '/index.php';
chdir(__DIR__ . '/wordpress');
require __DIR__ . '/wordpress/index.php';
