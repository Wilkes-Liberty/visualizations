<?php

declare(strict_types=1);

namespace Drupal\visualizations_app;

use Drupal\Core\Site\Settings;

/**
 * Publishes expiring snapshots on a separate application host.
 */
final class Runtime {

  /**
   * Returns deployment settings when the separate host and storage are ready.
   */
  public static function configuration(): ?array {
    $options = Settings::get('visualizations_app', []);
    $dir = $options['directory'] ?? '';
    $origin = $options['origin'] ?? '';
    $parent = $options['parent'] ?? '';
    if (!is_string($origin) || !is_string($parent) || !is_string($dir) || $dir === '' || $dir === '/' || realpath($dir) !== $dir || !is_dir($dir) || !is_writable($dir) || str_starts_with($dir . '/', \Drupal::root() . '/')) {
      return NULL;
    }
    $https = '#^https://[a-z0-9-]+(?:\.[a-z0-9-]+)+(?::[0-9]{1,5})?$#D';
    $local = preg_match('#^http://localhost:[0-9]+$#D', $origin) && preg_match('#^http://127\.0\.0\.1:[0-9]+$#D', $parent);
    if (!$local && (!preg_match($https, $parent) || !preg_match($https, $origin))) {
      return NULL;
    }
    $host = parse_url($origin, PHP_URL_HOST);
    $site = parse_url($parent, PHP_URL_HOST);
    // Require separate domains even when another port is available.
    if (!$host || !$site || str_ends_with('.' . $host, '.' . $site) || str_ends_with('.' . $site, '.' . $host)) {
      return NULL;
    }
    // Reject sibling hosts that could share site cookies. Operators must
    // also use independent registrable domains on multi-label suffixes.
    if (!$local && (filter_var($host, FILTER_VALIDATE_IP) || filter_var($site, FILTER_VALIDATE_IP)
      || array_slice(explode('.', $host), -2) === array_slice(explode('.', $site), -2))) {
      return NULL;
    }
    return $options;
  }

  /**
   * Role restrictions always imply live session checks.
   */
  public static function protectedReads(): bool {
    $config = \Drupal::config('visualizations_app.settings');
    return $config->get('protected') || $config->get('gate_roles');
  }

  /**
   * Creates a new browser origin for one launch, including author previews.
   */
  public static function publish(string $path, string $digest, string $entry, string $script, string $mount, int $id = 0, int $fid = 0): array {
    $options = self::configuration();
    if (!$options || $options['parent'] !== \Drupal::request()->getSchemeAndHttpHost() || !preg_match('/^[a-f0-9]{64}$/D', $digest)) {
      throw new \RuntimeException('The isolated host has not been configured.');
    }
    $dir = $options['directory'];
    $snapshot = $dir . '/app-' . $digest . '.zip';
    if (is_link($snapshot)) {
      throw new \RuntimeException('Invalid staging path.');
    }
    if (!is_file($snapshot)) {
      $tmp = tempnam($dir, 'stage-');
      if (!$tmp || dirname($tmp) !== $dir || !copy($path, $tmp) || hash_file('sha256', $tmp) !== $digest || !rename($tmp, $snapshot)) {
        if ($tmp && is_file($tmp)) {
          unlink($tmp);
        }
        throw new \RuntimeException('Cannot stage the selected package.');
      }
    }
    if (!hash_equals($digest, hash_file('sha256', $snapshot) ?: '')) {
      throw new \RuntimeException('The staged package changed.');
    }
    $minutes = min(60, max(1, (int) \Drupal::config('visualizations_app.settings')->get('minutes')));
    $expires = time() + 60 * $minutes;
    $key = bin2hex(random_bytes(24));
    $lease = compact('entry', 'script', 'mount', 'digest', 'expires', 'id');
    $lease['parent'] = $options['parent'];
    $lease['origin'] = $options['origin'];
    $launch = [];
    if (self::protectedReads()) {
      $launch['proof'] = bin2hex(random_bytes(32));
      $lease['proof'] = hash('sha256', $launch['proof']);
      $lease['callback'] = ReadAccess::issue($id, $digest, $expires, $fid);
    }
    $target = $dir . '/app-' . $key . '.json';
    $tmp = tempnam($dir, 'lease-');
    if (!$tmp || dirname($tmp) !== $dir || !touch($snapshot)
      || !file_put_contents($tmp, json_encode($lease, JSON_THROW_ON_ERROR), LOCK_EX) || !rename($tmp, $target)) {
      if ($tmp && is_file($tmp)) {
        unlink($tmp);
      }
      throw new \RuntimeException('Cannot create an application session.');
    }
    $launch['url'] = str_replace('://', '://' . $key . '.', $options['origin']) . '/' . implode('/', array_map('rawurlencode', explode('/', $entry)));
    return $launch;
  }

  /**
   * Invalidates a changed item's sessions or removes expired files on cron.
   */
  public static function expire(?int $id = NULL): void {
    $options = self::configuration();
    if (!$options) {
      return;
    }
    $dir = $options['directory'];
    foreach (new \DirectoryIterator($dir) as $file) {
      if (!$file->isFile() || $file->isLink()) {
        continue;
      }
      if (preg_match('/^app-[a-f0-9]{48}\.json$/D', $file->getFilename())) {
        $lease = json_decode((string) file_get_contents($file->getPathname()), TRUE);
        if ($id === -1 || ($lease['expires'] ?? 0) < time() || ($id !== NULL && ($lease['id'] ?? NULL) === $id)) {
          unlink($file->getPathname());
        }
      }
      elseif ($id === NULL && preg_match('/^app-[a-f0-9]{64}\.zip$/D', $file->getFilename()) && $file->getMTime() < time() - 7200) {
        unlink($file->getPathname());
      }
    }
  }

}
