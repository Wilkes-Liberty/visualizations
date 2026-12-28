<?php

declare(strict_types=1);

namespace Drupal\visualizations;

use Drupal\Core\Block\BlockPluginInterface;

/**
 * Optional public metadata contract for a registered visualization block.
 *
 * Callers must check plugin access and carry its cache metadata. Providers
 * must recheck current approval, return only documented public fields, and
 * omit HTML, script, credentials, raw configuration and private file paths.
 */
interface DataProviderInterface extends BlockPluginInterface {

  /**
   * Returns public data for this configured block, or NULL after revocation.
   *
   * @return array{kind: string, title: string, attribution: string, ...}|null
   *   Common fields plus the documented provider-specific attributes.
   */
  public function publicData(): ?array;

}
