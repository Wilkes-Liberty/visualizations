<?php

declare(strict_types=1);

namespace Drupal\visualizations_app;

use Drupal\field\Entity\FieldStorageConfig;
use Drupal\file\FileInterface;

/**
 * Applies an optional live role check without granting access to the ZIP.
 */
final class AppGate {

  /**
   * Checks the current session at launch, after normal Media and file access.
   *
   * A separate File Gate policy can require a challenge or a one-time grant.
   * The application host cannot enforce those requirements on individual
   * assets. Never turn such a package into a launch URL, even for a reviewer.
   */
  public static function allows(FileInterface $file): bool {
    try {
      $storage = FieldStorageConfig::loadByName('media', 'field_app_zip');
      if (!$storage || $storage->getSetting('uri_scheme') !== 'private'
        || !str_starts_with((string) $file->getFileUri(), 'private://')
        || $storage->getThirdPartySetting('file_gate', 'gated', FALSE)) {
        return FALSE;
      }
      $roles = \Drupal::config('visualizations_app.settings')->get('gate_roles') ?? [];
      $installed = \Drupal::moduleHandler()->moduleExists('file_gate');
      if (!$installed) {
        return $roles === [];
      }
      // Files may be shared across fields. Ask for the presence of any gate,
      // even when conflicting methods prevent resolving a single active gate.
      if (\Drupal::service('file_gate.resolver')->isGated($file) !== FALSE) {
        return FALSE;
      }
      if ($roles === []) {
        return TRUE;
      }
      if (!is_array($roles) || !array_is_list($roles)) {
        return FALSE;
      }
      // The plugin treats an empty allowlist as any authenticated account.
      // Reject malformed overrides before it can discard every role.
      foreach ($roles as $role) {
        if (!is_string($role) || !$role || $role !== trim($role)) {
          return FALSE;
        }
      }
      $method = \Drupal::service('plugin.manager.file_gate.gate_method')
        ->createInstance('authenticated', ['roles' => $roles]);
      return $method->grants($file, \Drupal::request()) === TRUE;
    }
    catch (\Throwable) {
      // A missing resolver, incompatible plugin or failed lookup denies launch.
      return FALSE;
    }
  }

}
