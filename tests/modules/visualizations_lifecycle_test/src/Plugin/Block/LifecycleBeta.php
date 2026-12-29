<?php

declare(strict_types=1);

namespace Drupal\visualizations_lifecycle_test\Plugin\Block;

use Drupal\Core\Block\Attribute\Block;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\visualizations_lifecycle_test\LifecycleVisualization;

/**
 * Second local example provider used to prove mixed placements.
 */
#[Block(
  id: 'lifecycle_beta',
  admin_label: new TranslatableMarkup('Lifecycle beta'),
  category: new TranslatableMarkup('Visualizations'),
)]
final class LifecycleBeta extends LifecycleVisualization {

  /**
   * {@inheritdoc}
   */
  protected function kind(): string {
    return 'beta';
  }

}
