<?php

declare(strict_types=1);

namespace Drupal\visualizations_app\Package;

/**
 * Inventories static applications without writing any archive-supplied paths.
 *
 * Only an isolated application origin may serve this active content. Inspection
 * verifies the envelope and scans the bytes. It cannot establish trust in code.
 */
final class AppArchive {

  private const MAX_BYTES = 67108864;
  private const MAX_TOTAL = 201326592;
  private const MAX_ENTRIES = 1024;
  private const MAX_RATIO = 200;

  /**
   * Inspects a private local ZIP after the caller has scanned the upload.
   *
   * The callback must explicitly accept every nonempty file. Its first argument
   * is a temporary read-only snapshot. Never use the second argument as a
   * destination on disk. Check the returned digest before publishing the ZIP.
   *
   * @return array{digest: string, entries: list<string>, pages: list<string>, start: string, script: string, mount: string, warnings: list<string>, external: list<string>, directories: int, bytes: int}
   *   Exact relative names and advisory dependency findings.
   *
   * @throws \InvalidArgumentException
   *   If the archive, any member or a scanner check fails.
   */
  public static function inspect(string $path, callable $scan): array {
    if (str_contains($path, "\0") || !(str_starts_with($path, '/') || preg_match('~^[A-Za-z]:[\\\\/]~', $path))
      || is_link($path) || !is_file($path) || !is_readable($path)
      || !($size = filesize($path)) || $size > self::MAX_BYTES) {
      throw new \InvalidArgumentException('Select a local ZIP file of up to 64 MiB.');
    }
    $deadline = hrtime(TRUE) + 180000000000;
    $archive = self::snapshot(fopen($path, 'rb'), $size, $deadline);
    $zip = NULL;
    try {
      $source = stream_get_meta_data($archive)['uri'];
      $digest = hash_file('sha256', $source);
      if (!$digest || !class_exists(\ZipArchive::class)) {
        throw new \InvalidArgumentException('Check local storage and the PHP ZIP extension.');
      }
      $count = self::entryCount($source, $size);
      $reader = new \ZipArchive();
      if ($reader->open($source, \ZipArchive::CHECKCONS | \ZipArchive::RDONLY) !== TRUE) {
        throw new \InvalidArgumentException('The ZIP file is inconsistent or unreadable.');
      }
      $zip = $reader;
      if ($zip->numFiles !== $count) {
        throw new \InvalidArgumentException('The ZIP directory is inconsistent.');
      }
      $members = self::members($zip);
      $review = new DependencyReview($members);
      foreach ($members as $name => $info) {
        $file = self::snapshot($zip->getStream($name), $info['size'], $deadline);
        try {
          $temporary = stream_get_meta_data($file)['uri'];
          if (hash_file('crc32b', $temporary) !== sprintf('%08x', $info['crc'])) {
            throw new \InvalidArgumentException("The checksum for $name failed. Keep the original ZIP and request a fresh copy.");
          }
          if ($info['size']) {
            self::scan($scan, $temporary, $name, $deadline);
            $review->read($name, $temporary);
          }
        }
        finally {
          fclose($file);
        }
      }
      $result = $review->result();
      clearstatcache(TRUE, $path);
      if (hrtime(TRUE) > $deadline || !is_file($path) || is_link($path) || filesize($path) !== $size
        || !hash_equals($digest, (string) hash_file('sha256', $path))) {
        throw new \InvalidArgumentException('The package changed or inspection timed out. Try again.');
      }
      return [
        'digest' => $digest,
        'entries' => array_keys($members),
        'directories' => $count - count($members),
        'bytes' => array_sum(array_column($members, 'size')),
      ] + $result;
    }
    finally {
      if ($zip) {
        $zip->close();
      }
      fclose($archive);
    }
  }

  /**
   * Returns the allowed media type for a previously inspected inventory entry.
   */
  public static function contentType(string $path): string {
    return match (strtolower(pathinfo($path, PATHINFO_EXTENSION))) {
      'htm', 'html' => 'text/html',
      'js', 'mjs' => 'text/javascript',
      'css' => 'text/css',
      'json', 'map' => 'application/json',
      'geojson' => 'application/geo+json',
      'webmanifest' => 'application/manifest+json',
      'txt', 'glsl', 'vert', 'frag' => 'text/plain',
      'csv' => 'text/csv',
      'tsv' => 'text/tab-separated-values',
      'jpg', 'jpeg' => 'image/jpeg',
      'png' => 'image/png',
      'gif' => 'image/gif',
      'webp' => 'image/webp',
      'avif' => 'image/avif',
      'svg' => 'image/svg+xml',
      'ico' => 'image/vnd.microsoft.icon',
      'woff' => 'font/woff',
      'woff2' => 'font/woff2',
      'ttf' => 'font/ttf',
      'otf' => 'font/otf',
      'obj' => 'model/obj',
      'mtl' => 'model/mtl',
      'stl' => 'model/stl',
      'gltf' => 'model/gltf+json',
      'glb' => 'model/gltf-binary',
      'ktx2' => 'image/ktx2',
      'bin', 'ply', 'drc' => 'application/octet-stream',
      default => throw new \InvalidArgumentException("The file $path has an unsupported type. Keep the original ZIP and ask the author for a web export using supported file types."),
    };
  }

  /**
   * Bounds the ZIP directory before opening it with libzip.
   */
  private static function entryCount(string $path, int $size): int {
    $end = $size >= 22 ? file_get_contents($path, FALSE, NULL, -22) : FALSE;
    if (!$end || !str_starts_with($end, "PK\x05\x06") || file_get_contents($path, FALSE, NULL, 0, 4) !== "PK\x03\x04") {
      throw new \InvalidArgumentException('Create a standard ZIP without an archive comment.');
    }
    $info = unpack('vdisk/vstart/vlocal/vcount/Vlength/Voffset/vcomment', $end, 4);
    if (!$info || $info['disk'] || $info['start'] || $info['comment'] || !$info['count']
      || $info['local'] !== $info['count'] || $info['count'] > self::MAX_ENTRIES
      || $info['length'] > 1048576 || $info['offset'] + $info['length'] !== $size - 22) {
      throw new \InvalidArgumentException('Use one standard ZIP with at most 1,024 entries and a directory of up to 1 MiB.');
    }
    return $info['count'];
  }

  /**
   * Validates metadata for every member before expanding any data.
   */
  private static function members(\ZipArchive $zip): array {
    $members = [];
    $seen = [];
    $folders = [];
    $remaining = self::MAX_TOTAL;
    for ($i = 0; $i < $zip->numFiles; $i++) {
      $info = $zip->statIndex($i);
      $name = $info['name'] ?? '';
      $folder = str_ends_with($name, '/');
      if (!$info || $name !== $zip->getNameIndex($i, \ZipArchive::FL_ENC_RAW)
        || !$zip->getExternalAttributesIndex($i, $system, $attributes)
        || !in_array(($attributes >> 16) & 0170000, [0, $folder ? 0040000 : 0100000], TRUE)
        || ($attributes & 0x400) || $info['encryption_method'] !== \ZipArchive::EM_NONE
        || !in_array($info['comp_method'], [\ZipArchive::CM_STORE, \ZipArchive::CM_DEFLATE], TRUE)) {
        throw new \InvalidArgumentException('Use unencrypted regular files and folders in UTF-8.');
      }
      self::checkName($name, $folder, $seen, $folders);
      if ($folder) {
        if ($info['size'] !== 0 || $info['crc'] !== 0) {
          throw new \InvalidArgumentException('Folders cannot contain file data.');
        }
        continue;
      }
      self::contentType($name);
      if ($info['size'] < 0 || $info['size'] > min(self::MAX_BYTES, $remaining)
        || $info['size'] > self::MAX_RATIO * $info['comp_size']) {
        throw new \InvalidArgumentException('Allow up to 64 MiB per file, 192 MiB in total and a compression ratio of 200 to 1.');
      }
      $remaining -= $info['size'];
      $members[$name] = $info;
    }
    return $members;
  }

  /**
   * Allows dots within names but rejects aliases and path collisions.
   */
  private static function checkName(string $name, bool $folder, array &$seen, array &$folders): void {
    $path = $folder ? substr($name, 0, -1) : $name;
    $parts = explode('/', $path);
    if (strlen($path) > 512 || count($parts) > 16) {
      throw new \InvalidArgumentException('Shorten paths to 512 bytes and at most 16 components.');
    }
    $prefix = '';
    foreach ($parts as $part) {
      if (strlen($part) > 255 || !preg_match('/^[\p{L}\p{N}_-][\p{L}\p{N}_ .()+@,-]*$/uD', $part)
        || rtrim($part, '. ') !== $part || preg_match('/^(con|prn|aux|nul|com[1-9]|lpt[1-9])(\.|$)/iD', $part)) {
        throw new \InvalidArgumentException('Use relative paths without hidden files, reserved names or traversal.');
      }
      if ($prefix !== '') {
        $key = mb_strtolower($prefix, 'UTF-8');
        if (($seen[$key] ?? NULL) === FALSE || ($folders[$key] ?? $prefix) !== $prefix) {
          throw new \InvalidArgumentException('A folder name conflicts with another path.');
        }
        $folders[$key] = $prefix;
      }
      $prefix = $prefix === '' ? $part : "$prefix/$part";
    }
    $key = mb_strtolower($path, 'UTF-8');
    if (isset($seen[$key]) || (isset($folders[$key]) && (!$folder || $folders[$key] !== $path))) {
      throw new \InvalidArgumentException('Use unique names for files and folders, including letter case.');
    }
    $seen[$key] = $folder;
    if ($folder) {
      $folders[$key] = $path;
    }
  }

  /**
   * Copies the exact declared size into a random private temporary file.
   *
   * @return resource
   *   A handle that deletes the snapshot when closed.
   */
  private static function snapshot(mixed $input, int $size, int $deadline) {
    if (!is_resource($input)) {
      throw new \InvalidArgumentException('A package stream could not be opened.');
    }
    $output = NULL;
    try {
      $output = tmpfile();
      $path = $output ? realpath(stream_get_meta_data($output)['uri']) : FALSE;
      if (!$path || (defined('DRUPAL_ROOT') && str_starts_with($path, DRUPAL_ROOT . '/')) || !chmod($path, 0600)) {
        throw new \InvalidArgumentException('Provide private temporary storage outside the web root.');
      }
      while (!feof($input)) {
        $chunk = fread($input, min(65536, $size + 1));
        if ($chunk === FALSE || ($chunk === '' && !feof($input)) || strlen($chunk) > $size
          || hrtime(TRUE) > $deadline || fwrite($output, $chunk) !== strlen($chunk)) {
          throw new \InvalidArgumentException('A stream exceeded its size or inspection time limit.');
        }
        $size -= strlen($chunk);
      }
      if ($size !== 0 || !fflush($output) || !chmod($path, 0400)) {
        throw new \InvalidArgumentException('A package stream ended unexpectedly.');
      }
      return $output;
    }
    catch (\Throwable $exception) {
      if (is_resource($output)) {
        fclose($output);
      }
      throw $exception;
    }
    finally {
      fclose($input);
    }
  }

  /**
   * Accepts only a clean scanner result for the same immutable bytes.
   */
  private static function scan(callable $scan, string $path, string $name, int $deadline): void {
    $head = file_get_contents($path, FALSE, NULL, 0, 512);
    if ($head === FALSE || preg_match('/^(PK\x03\x04|PK\x05\x06|PK\x07\x08|Rar!|7z\xbc\xaf|BZh|\x1f\x8b|\xfd7zXZ|\x7fELF|MZ|#!)/', $head)
      || substr($head, 257, 5) === 'ustar') {
      throw new \InvalidArgumentException("The file $name looks like a nested archive or executable. Keep the original ZIP and ask the author for a static web export.");
    }
    $hash = hash_file('sha256', $path);
    try {
      $clean = $scan($path, $name);
    }
    catch (\Throwable) {
      $clean = FALSE;
    }
    clearstatcache(TRUE, $path);
    if ($clean !== TRUE || !$hash || hrtime(TRUE) > $deadline || !is_file($path)
      || is_link($path) || hash_file('sha256', $path) !== $hash) {
      throw new \InvalidArgumentException("The scanner could not verify $name. Check scanner status and the upload limits.");
    }
  }

}
