<?php

declare(strict_types=1);

namespace Drupal\visualizations\Plugin\EntityReferenceSelection;

use Drupal\Core\Entity\Attribute\EntityReferenceSelection;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\media\Plugin\EntityReferenceSelection\MediaSelection;

/**
 * Limits the inventory picker to Media this account can actually view.
 */
#[EntityReferenceSelection(
  id: 'visualizations_report_media',
  label: new TranslatableMarkup('Visualization placement report selection'),
  entity_types: ['media'],
  group: 'visualizations_report_media',
  weight: 1,
)]
final class ReportMediaSelection extends MediaSelection {

  /**
   * {@inheritdoc}
   */
  public function getReferenceableEntities($match = NULL, $match_operator = 'CONTAINS', $limit = 0): array {
    $groups = parent::getReferenceableEntities($match, $match_operator, $limit);
    foreach ($groups as $bundle => $labels) {
      $visible = $this->visibleIds(array_keys($labels));
      $groups[$bundle] = array_intersect_key($labels, array_flip($visible));
    }
    return array_filter($groups);
  }

  /**
   * {@inheritdoc}
   */
  public function validateReferenceableEntities(array $ids): array {
    return $this->visibleIds(parent::validateReferenceableEntities($ids));
  }

  /**
   * Rechecks Media translation access after the indexed candidate query.
   */
  private function visibleIds(array $ids): array {
    $visible = [];
    foreach ($this->entityTypeManager->getStorage('media')->loadMultiple($ids) as $id => $media) {
      if ($this->entityRepository->getTranslationFromContext($media)->access('view', $this->currentUser)) {
        $visible[] = $id;
      }
    }
    return $visible;
  }

}
