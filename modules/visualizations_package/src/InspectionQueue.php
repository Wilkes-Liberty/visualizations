<?php

declare(strict_types=1);

namespace Drupal\visualizations_package;

use Drupal\Component\Datetime\TimeInterface;
use Drupal\Core\Database\Connection;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Lock\LockBackendInterface;
use Drupal\Core\Session\AccountInterface;
use Drupal\Core\Site\Settings;
use Drupal\file\FileInterface;
use Drupal\upload_guard\PackageInspector;
use Drupal\upload_guard\UnsupportedMemberException;

/**
 * Queues metadata only. Workers cannot create files, Media or revisions.
 */
final class InspectionQueue {

  public const INTAKE = 'private://visualization-intake/';
  private const TABLE = 'visualizations_package_review';

  /**
   * Constructs the inspection queue.
   */
  public function __construct(
    private readonly Connection $database,
    private readonly EntityTypeManagerInterface $entities,
    private readonly AccountInterface $account,
    private readonly LockBackendInterface $lock,
    private readonly PackageInspector $inspector,
    private readonly TimeInterface $time,
    private readonly ReviewedPackage $review,
  ) {}

  /**
   * Chooses the preview path without increasing the scanner's byte limits.
   */
  public function background(FileInterface $file): bool {
    $threshold = (int) Settings::get('visualizations_package_background_bytes', 4194304);
    return $file->getSize() >= max(1, min(4194304, $threshold));
  }

  /**
   * Loads the current editor's temporary upload, including on confirmation.
   */
  public function archive(int $fid, ?string $uuid = NULL): FileInterface {
    return $this->load($fid, (int) $this->account->id(), $uuid);
  }

  /**
   * Refuses changed ownership, identity, storage or usage status.
   *
   * @throws \RuntimeException
   *   The file cannot safely be inspected or deleted by this queue.
   */
  private function load(int $fid, int $uid, ?string $uuid): FileInterface {
    $file = $this->entities->getStorage('file')->loadUnchanged($fid);
    if (!$uid || !$file instanceof FileInterface || !$file->isTemporary()
      || ($uuid !== NULL && $uuid !== $file->uuid()) || $file->getOwnerId() != $uid
      || !str_starts_with($file->getFileUri(), self::INTAKE)) {
      throw new \RuntimeException();
    }
    return $file;
  }

  /**
   * Adds a request under the form's file lock. The primary key bounds retries.
   */
  public function enqueue(FileInterface $file, int $id, int $revision): void {
    if (!$this->account->isAuthenticated() || !$this->account->hasPermission('import visualization packages')
      || $file->getOwnerId() != $this->account->id() || !$file->isTemporary()
      || !str_starts_with($file->getFileUri(), self::INTAKE) || $file->getSize() > 33554432) {
      throw new \RuntimeException();
    }
    $this->database->insert(self::TABLE)->fields([
      'uid' => $this->account->id(),
      'fid' => $file->id(),
      'uuid' => $file->uuid(),
      'token' => bin2hex(random_bytes(16)),
      'state' => 'pending',
      'expires' => $this->time->getCurrentTime() + 14400,
      'details' => json_encode(['id' => $id, 'revision' => $revision], JSON_THROW_ON_ERROR),
    ])->execute();
  }

  /**
   * Returns only the signed-in editor's own status and reviewed metadata.
   *
   * @phpstan-impure
   */
  public function status(): ?array {
    if (!$this->account->isAuthenticated() || !$this->account->hasPermission('import visualization packages')) {
      return NULL;
    }
    $row = $this->database->select(self::TABLE, 'r')->fields('r')
      ->condition('uid', $this->account->id())->execute()->fetchAssoc();
    if (!$row) {
      return NULL;
    }
    $row['fid'] = (int) $row['fid'];
    $row['expires'] = (int) $row['expires'];
    if ($row['expires'] <= $this->time->getCurrentTime()) {
      $row['state'] = 'expired';
    }
    $row['details'] = json_decode($row['details'], TRUE, 8, JSON_THROW_ON_ERROR);
    return $row;
  }

  /**
   * A stale form must not discard a newer request by the same author.
   */
  public function forget(string $token): void {
    $this->database->delete(self::TABLE)
      ->condition('uid', $this->account->id())->condition('token', $token)->execute();
  }

  /**
   * Reclaims up to 25 expired requests and starts at most two inspections.
   */
  public function run(): void {
    $now = $this->time->getCurrentTime();
    $expired = $this->database->select(self::TABLE, 'r')->fields('r', ['uid', 'fid', 'token'])
      ->condition('expires', $now, '<=')->orderBy('expires')->range(0, 25)->execute()->fetchAll();
    $pending = $this->database->select(self::TABLE, 'r')->fields('r', ['uid', 'fid', 'token'])
      ->condition('state', 'pending')->condition('expires', $now, '>')->orderBy('expires')->orderBy('uid')
      ->range(0, 2)->execute()->fetchAll();
    $deadline = hrtime(TRUE) + 30000000000;
    foreach (array_merge($expired, $pending) as $candidate) {
      if (hrtime(TRUE) >= $deadline) {
        break;
      }
      $key = 'visualizations_package:file:' . $candidate->fid;
      if (!$this->lock->acquire($key, 600)) {
        continue;
      }
      try {
        // Cancellation or a concurrent cron run may have changed the row.
        $row = $this->database->select(self::TABLE, 'r')->fields('r')
          ->condition('uid', $candidate->uid)->condition('token', $candidate->token)
          ->execute()->fetchAssoc();
        if ($row) {
          $this->process($row);
        }
      }
      finally {
        $this->lock->release($key);
      }
    }
  }

  /**
   * Validates once for preview, preserving only the metadata needed for review.
   */
  private function process(array $row): void {
    $uid = (int) $row['uid'];
    $expired = $row['expires'] <= $this->time->getCurrentTime();
    if (!$expired && $row['state'] !== 'pending') {
      return;
    }
    try {
      $file = $this->load((int) $row['fid'], $uid, $row['uuid']);
      $owner = $this->entities->getStorage('user')->loadUnchanged($uid);
      if ($expired || !$owner || !$owner->isActive() || !$owner->hasPermission('import visualization packages')) {
        throw new \RuntimeException();
      }
      $details = json_decode($row['details'], TRUE, 8, JSON_THROW_ON_ERROR);
      $result = $this->inspector->inspect($file, $this->review->inspect(...));
      unset($result['data']);
      $details += $result + ['source' => $file->getFilename()];
      $state = 'ready';
    }
    catch (\Exception $error) {
      if (isset($file)) {
        $file->delete();
      }
      if ($expired) {
        $this->database->delete(self::TABLE)
          ->condition('uid', $uid)->condition('token', $row['token'])->execute();
        return;
      }
      $state = 'failed';
      $details = match (TRUE) {
        $error instanceof UnsupportedMemberException => ['unsupported' => $error->member],
        $error instanceof MissingComponentsException => ['missing' => $error->names],
        default => [],
      };
    }
    $this->database->update(self::TABLE)->fields([
      'state' => $state,
      'expires' => $this->time->getCurrentTime() + 900,
      'details' => json_encode($details, JSON_THROW_ON_ERROR),
    ])->condition('uid', $uid)->condition('token', $row['token'])->execute();
  }

}
