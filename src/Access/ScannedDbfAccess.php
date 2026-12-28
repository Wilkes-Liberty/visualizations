<?php

declare(strict_types=1);

namespace Drupal\visualizations\Access;

use Drupal\Core\Access\AccessResult;
use Drupal\Core\Access\AccessResultInterface;
use Drupal\Core\Session\AccountInterface;
use Drupal\file\FileInterface;

/**
 * Allows the draft form only for a private DBF owned by the current account.
 *
 * Scanning is the caller's responsibility. This check only confirms the file
 * is a private .dbf the author uploaded, so the route cannot be used to read
 * another account's files.
 */
final class ScannedDbfAccess {

  /**
   * Checks route access for a scanned attribute table.
   */
  public function access(FileInterface $file, AccountInterface $account): AccessResultInterface {
    $allowed = $account->isAuthenticated()
      && $account->hasPermission('draft visualization attribute tables')
      && !$file->isNew()
      && (int) $file->getOwnerId() === (int) $account->id()
      && str_starts_with((string) $file->getFileUri(), 'private://')
      && strtolower(pathinfo($file->getFilename(), PATHINFO_EXTENSION)) === 'dbf';
    return AccessResult::allowedIf($allowed)
      ->cachePerPermissions()
      ->cachePerUser()
      ->addCacheableDependency($file);
  }

}
