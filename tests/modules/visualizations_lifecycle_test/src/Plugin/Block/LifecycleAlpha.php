<?php

declare(strict_types=1);

namespace Drupal\visualizations_lifecycle_test\Plugin\Block;

use Drupal\Core\Block\Attribute\Block;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\visualizations_lifecycle_test\LifecycleVisualization;

/**
 * First local example provider used to prove mixed placements.
 */
#[Block(
  id: 'lifecycle_alpha',
  admin_label: new TranslatableMarkup('Lifecycle alpha'),
  category: new TranslatableMarkup('Visualizations'),
)]
final class LifecycleAlpha extends LifecycleVisualization {

  /**
   * {@inheritdoc}
   */
  protected function kind(): string {
    return 'alpha';
  }

}
