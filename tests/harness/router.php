<?php

/**
 * @file
 * Serves local map tiles and Drupal from the PHP built-in server.
 */

declare(strict_types=1);

$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
$cwd = getcwd() ?: '.';
$web = is_dir($cwd . '/web') ? $cwd . '/web' : $cwd;
chdir($web);
if (preg_match('#^/tiles/.+\.png$#', $path) === 1) {
  header('Content-Type: image/png');
  header('Cache-Control: public, max-age=60');
  readfile($web . '/tiles/blank.png');
  return TRUE;
}
$file = $web . $path;
if ($path !== '/' && is_file($file)) {
  return FALSE;
}
$_SERVER['SCRIPT_NAME'] = '/index.php';
require $web . '/index.php';
