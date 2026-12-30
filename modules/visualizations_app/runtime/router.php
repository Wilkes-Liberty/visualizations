<?php

/**
 * @file
 * Front controller for the isolated host. Run outside the Drupal virtual host.
 */

declare(strict_types=1);

use Drupal\visualizations_app\Package\AppArchive;

require_once dirname(__DIR__) . '/src/Package/AppArchive.php';

header('Cache-Control: private, no-store');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');
header('Cross-Origin-Resource-Policy: same-origin');
header('Permissions-Policy: camera=(), microphone=(), geolocation=(), payment=(), usb=()');
http_response_code(404);
$directory = getenv('APP_DIRECTORY');
$origin = getenv('APP_ORIGIN');
$parent = getenv('APP_PARENT');
$host = $_SERVER['HTTP_HOST'] ?? '';
if (isset($_SERVER['HTTP_SERVICE_WORKER']) || ($_SERVER['HTTP_SEC_FETCH_DEST'] ?? '') === 'document') {
  exit;
}
if (!$directory || !$origin || !$parent || !preg_match('/^([a-f0-9]{48})\./D', $host, $match)
  || !in_array($_SERVER['REQUEST_METHOD'], ['GET', 'HEAD', 'POST'], TRUE)
  || substr($host, 49) !== preg_replace('#^https?://#', '', $origin)) {
  exit;
}
$file = $directory . '/app-' . $match[1] . '.json';
if (!is_file($file) || is_link($file)) {
  exit;
}
$lease = json_decode((string) file_get_contents($file), TRUE);
if (($lease['expires'] ?? 0) <= time() || ($lease['origin'] ?? NULL) !== $origin || ($lease['parent'] ?? NULL) !== $parent
  || !preg_match('/^[a-f0-9]{64}$/D', $lease['digest'] ?? '')) {
  exit;
}
if (isset($lease['proof']) || isset($lease['callback'])) {
  $bind = $_SERVER['REQUEST_METHOD'] === 'POST';
  if ($bind && (($_SERVER['HTTP_ORIGIN'] ?? '') !== $parent || $_SERVER['REQUEST_URI'] !== '/.session')) {
    exit;
  }
  $proof = $bind ? file_get_contents('php://input', FALSE, NULL, 0, 65) : filter_input(INPUT_COOKIE, '__Host-AppSession', FILTER_UNSAFE_RAW);
  if (!is_string($proof) || !preg_match('/^[a-f0-9]{64}$/D', $proof)
    || !hash_equals($lease['proof'] ?? '', hash('sha256', $proof))
    || !preg_match('/^[a-f0-9]{64}$/D', $lease['callback'] ?? '')
    || !function_exists('curl_init')) {
    exit;
  }
  // The fixed Drupal origin is supplied only by the deployment. Forward no
  // browser headers, file names, cookies or user-controlled destinations.
  $request = curl_init($parent . '/interactive-application/check');
  if (!$request) {
    exit;
  }
  $allowed = FALSE;
  curl_setopt_array($request, [
    CURLOPT_POST => TRUE,
    CURLOPT_POSTFIELDS => $lease['callback'],
    CURLOPT_HTTPHEADER => ['Content-Type: application/octet-stream'],
    CURLOPT_FOLLOWLOCATION => FALSE,
    CURLOPT_CONNECTTIMEOUT => 2,
    CURLOPT_TIMEOUT => 5,
    CURLOPT_RETURNTRANSFER => TRUE,
    CURLOPT_HEADERFUNCTION => static function ($handle, string $header) use (&$allowed): int {
      if (strtolower(trim($header)) === 'x-app-read: allowed') {
        $allowed = TRUE;
      }
      return strlen($header);
    },
  ]);
  if (curl_exec($request) !== '' || curl_getinfo($request, CURLINFO_HTTP_CODE) !== 204 || !$allowed) {
    exit;
  }
  if ($bind) {
    $ttl = $lease['expires'] - time();
    if ($ttl <= 0) {
      exit;
    }
    header('Access-Control-Allow-Origin: ' . $parent);
    header('Access-Control-Allow-Credentials: true');
    header("Set-Cookie: __Host-AppSession=$proof; Path=/; Max-Age=$ttl; HttpOnly; Secure; SameSite=None; Partitioned");
    http_response_code(204);
    exit;
  }
}
elseif ($_SERVER['REQUEST_METHOD'] === 'POST') {
  exit;
}
$path = rawurldecode(substr(explode('?', $_SERVER['REQUEST_URI'], 2)[0], 1));
if ($path === '' || str_contains($path, '\\') || preg_match('#(?:^|/)\.{0,2}(?:/|$)|[\x00-\x1f\x7f]#', $path)) {
  exit;
}
$zip = new ZipArchive();
$snapshot = $directory . '/app-' . $lease['digest'] . '.zip';
if (!is_file($snapshot) || is_link($snapshot) || $zip->open($snapshot, ZipArchive::RDONLY) !== TRUE) {
  exit;
}
$root = dirname($lease['entry']);
$mount = trim($lease['mount'], '/');
if ($mount !== '' && str_starts_with($path, $mount . '/')) {
  $path = substr($path, strlen($mount) + 1);
  if ($root !== '.' && $zip->locateName($path) === FALSE) {
    $path = $root . '/' . $path;
  }
}
try {
  $type = AppArchive::contentType($path);
}
catch (InvalidArgumentException) {
  exit;
}
$stream = $zip->getStream($path);
if (!$stream) {
  exit;
}
if ($_SERVER['REQUEST_METHOD'] === 'HEAD') {
  header('Access-Control-Allow-Origin: ' . $parent);
  header('Access-Control-Allow-Credentials: true');
  header('Cross-Origin-Resource-Policy: cross-origin');
}
header("Content-Security-Policy: sandbox allow-scripts allow-same-origin allow-downloads; default-src 'none'; frame-ancestors $parent; base-uri 'none'; form-action 'none'; script-src 'self' 'unsafe-inline'; style-src 'self' 'unsafe-inline'; img-src 'self' data: blob:; font-src 'self' data:; media-src 'self' blob:; connect-src 'self'; worker-src 'none'; object-src 'none'");
header('Content-Type: ' . $type . (str_starts_with($type, 'text/') ? '; charset=UTF-8' : ''));
http_response_code(200);
if ($_SERVER['REQUEST_METHOD'] === 'GET') {
  if ($path === $lease['entry'] && $lease['script'] !== '') {
    $script = '/' . implode('/', array_map('rawurlencode', explode('/', $lease['script'])));
    $document = stream_get_contents($stream);
    $tag = '<script defer src="' . $script . '"></script>';
    $end = stripos($document, '</body>');
    echo $end === FALSE ? $document . $tag : substr_replace($document, $tag, $end, 0);
  }
  else {
    fpassthru($stream);
  }
}
fclose($stream);
$zip->close();
