<?php

declare(strict_types=1);

namespace Drupal\visualizations\Plugin\EntityReferenceSelection;

use Drupal\Core\Entity\Attribute\EntityReferenceSelection;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\media\MediaInterface;
use Drupal\media\Plugin\EntityReferenceSelection\MediaSelection;
use Drupal\visualizations\Catalog;
use Symfony\Component\DependencyInjection\ContainerInterface;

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
   * Catalog used to hide still-approved items from the Withdrawn filter.
   */
  protected Catalog $catalog;

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container, array $configuration, $plugin_id, $plugin_definition): static {
    $instance = parent::create($container, $configuration, $plugin_id, $plugin_definition);
    $instance->catalog = $container->get('visualizations.catalog');
    return $instance;
  }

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
    $withdrawn = !empty($this->configuration['withdrawn']);
    $visible = [];
    foreach ($this->entityTypeManager->getStorage('media')->loadMultiple($ids) as $id => $media) {
      $translation = $this->entityRepository->getTranslationFromContext($media);
      if (!$translation->access('view', $this->currentUser)) {
        continue;
      }
      if ($withdrawn && !$this->withdrawnCatalog($translation)) {
        continue;
      }
      $visible[] = $id;
    }
    return $visible;
  }

  /**
   * Requires a readable visualization field whose catalog item is withdrawn.
   */
  private function withdrawnCatalog(MediaInterface $media): bool {
    $source = $media->getSource();
    $name = $source->getConfiguration()['source_field'] ?? '';
    if ($source->getPluginId() !== 'visualization' || !$media->hasField($name)) {
      return FALSE;
    }
    $field = $media->get($name);
    if (!$field->access('view', $this->currentUser)) {
      return FALSE;
    }
    $value = (string) ($field->getValue()[0]['value'] ?? '');
    return $value !== '' && !$this->catalog->approved($value);
  }

}
