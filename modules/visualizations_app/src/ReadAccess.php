<?php

declare(strict_types=1);

namespace Drupal\visualizations_app;

use Drupal\Component\Utility\Crypt;
use Drupal\file\Entity\File;
use Drupal\file\FileInterface;
use Drupal\media\Entity\Media;
use Drupal\user\Entity\User;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Rechecks protected application reads without forwarding browser cookies.
 */
final class ReadAccess {

  private const COLLECTION = 'visualizations_app.read_access';

  /**
   * Binds a private callback credential to this session and launch.
   *
   * For a reviewer's unpublished preview, pass zero as the Media ID and the
   * selected file ID as $fid. The isolated host must keep the credential
   * private and send it only to the callback.
   *
   * @throws \RuntimeException
   *   If a protected launch cannot be authorized or recorded.
   */
  public static function issue(int $id, string $digest, int $expires, int $fid = 0): string {
    try {
      $request = \Drupal::request();
      $uid = (int) \Drupal::currentUser()->id();
      $ttl = $expires - time();
      if ($uid > 0 && $ttl > 0 && $ttl <= 3600 && $request->hasSession()
        && $request->getSession()->isStarted() && $request->getSession()->getId() !== '') {
        $sid = Crypt::hashBase64($request->getSession()->getId());
        $binding = self::authorize($id, $digest, $uid, $sid, $fid, TRUE);
        if ($binding !== NULL) {
          $credential = bin2hex(random_bytes(32));
          $record = compact('id', 'digest', 'uid', 'sid', 'expires') + $binding;
          $store = \Drupal::keyValueExpirable(self::COLLECTION);
          // Core measures the store lifetime from the start of this request.
          $lifetime = $expires - \Drupal::time()->getRequestTime();
          if ($store->setWithExpireIfNotExists(hash('sha256', $credential), $record, $lifetime)) {
            return $credential;
          }
        }
      }
    }
    catch (\Throwable) {
      // Do not expose session, storage or account details to the caller.
    }
    throw new \RuntimeException('Protected application access is unavailable.');
  }

  /**
   * Accepts only a server-to-server POST containing one raw credential.
   */
  public function check(Request $request): Response {
    $headers = ['Cache-Control' => 'private, no-store'];
    try {
      if ($request->getRealMethod() === 'POST' && $request->isMethod('POST')
        && !$request->query->count() && !$request->cookies->count()
        && !$request->headers->has('Authorization') && !$request->headers->has('Origin')
        && $request->headers->get('Content-Type') === 'application/octet-stream') {
        // Bound the read even if the client omitted the content length.
        $stream = $request->getContent(TRUE);
        $credential = stream_get_contents($stream, 65);
        if (is_string($credential) && preg_match('/^[a-f0-9]{64}$/D', $credential) && self::valid($credential)) {
          return new Response('', 204, $headers + ['X-App-Read' => 'allowed']);
        }
      }
    }
    catch (\Throwable) {
      // Missing services and unexpected access failures must deny the read.
    }
    return new Response('', 404, $headers);
  }

  /**
   * Requires the exact revision approved at launch, including for later reads.
   */
  private static function valid(string $credential): bool {
    $record = \Drupal::keyValueExpirable(self::COLLECTION)->get(hash('sha256', $credential));
    if (!is_array($record) || ($record['expires'] ?? 0) <= time() || !isset($record['revision'])) {
      return FALSE;
    }
    $binding = self::authorize($record['id'], $record['digest'], $record['uid'], $record['sid'], $record['fid']);
    return $binding && $record['revision'] === $binding['revision'] && $record['fid'] === $binding['fid']
      && hash_equals($record['source'], $binding['source']);
  }

  /**
   * Verifies the live account, session, file and applicable Media access.
   *
   * @return array{revision: int, fid: int, source: string}|null
   *   Authorized revision, file ID and path fingerprint, or NULL on denial.
   */
  private static function authorize(int $id, string $digest, int $uid, string $sid, int $fid, bool $launch = FALSE): ?array {
    $config = \Drupal::config('visualizations_app.settings');
    if ($id < 0 || $uid <= 0 || !preg_match('/^[a-f0-9]{64}$/D', $digest)
      || !Runtime::protectedReads()
      || ($id > 0 && !$config->get('enabled'))) {
      return NULL;
    }
    // Core stores hashed session IDs. Checking the row directly never opens,
    // refreshes or recreates the user's session on a background asset request.
    $options = \Drupal::service('session_configuration')->getOptions(\Drupal::request());
    $lifetime = (int) ($options['gc_maxlifetime'] ?? 0);
    if ($lifetime <= 0 || !\Drupal::database()->select('sessions', 's')
      ->fields('s', ['uid'])
      ->condition('uid', $uid)
      ->condition('sid', $sid)
      ->condition('timestamp', time() - $lifetime, '>')
      ->execute()->fetchField()) {
      return NULL;
    }
    $account = User::load($uid);
    if (!$account || !$account->isAuthenticated() || !$account->isActive()) {
      return NULL;
    }
    $switcher = \Drupal::service('account_switcher');
    $switcher->switchTo($account);
    try {
      if ($id === 0) {
        if ($fid <= 0 || !$account->hasPermission('review interactive applications')) {
          return NULL;
        }
        $file = File::load($fid);
        if (!$file || !$file->access('view', $account) || !$file->get('uri')->access('view', $account)) {
          return NULL;
        }
        $revision = 0;
      }
      else {
        if (!$account->hasPermission('open protected interactive applications')) {
          return NULL;
        }
        $media = Media::load($id);
        if (!$media || !AppMedia::access($media, $account)->isAllowed()
          || !hash_equals($digest, (string) $media->get('field_app_digest')->value)) {
          return NULL;
        }
        $file = $media->get('field_app_zip')->entity;
        $revision = (int) $media->getRevisionId();
      }
      if (!$file instanceof FileInterface || !AppGate::allows($file)) {
        return NULL;
      }
      $path = Review::path($file);
      // Previews have no saved Media digest. Verify their bytes once at launch.
      if ($launch && $id === 0 && !hash_equals($digest, hash_file('sha256', $path) ?: '')) {
        return NULL;
      }
      return [
        'revision' => $revision,
        'fid' => (int) $file->id(),
        'source' => hash('sha256', $path),
      ];
    }
    finally {
      $switcher->switchBack();
    }
  }

}
