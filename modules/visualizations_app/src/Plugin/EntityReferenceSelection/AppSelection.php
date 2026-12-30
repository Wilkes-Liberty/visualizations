<?php

declare(strict_types=1);

namespace Drupal\visualizations_app\Plugin\EntityReferenceSelection;

use Drupal\Component\Utility\Html;
use Drupal\Core\Entity\Attribute\EntityReferenceSelection;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\media\Plugin\EntityReferenceSelection\MediaSelection;
use Drupal\visualizations_app\AppMedia;

/**
 * Filters application suggestions and typed IDs by publication and access.
 */
#[EntityReferenceSelection(
  id: 'visualizations_app:media',
  label: new TranslatableMarkup('Published interactive applications'),
  group: 'visualizations_app',
  weight: 0,
  entity_types: ['media'],
)]
final class AppSelection extends MediaSelection {

  /**
   * {@inheritdoc}
   */
  protected function buildEntityQuery($match = NULL, $match_operator = 'CONTAINS') {
    return parent::buildEntityQuery($match, $match_operator)
      ->condition('bundle', 'visualizations_app')
      ->condition('status', 1)
      ->sort('name')
      ->sort('mid');
  }

  /**
   * Checks each result before revealing its name.
   */
  private function accessible(array $ids): array {
    $options = [];
    if ($this->currentUser->hasPermission('configure interactive application placements')) {
      foreach ($this->entityTypeManager->getStorage('media')->loadMultiple($ids) as $id => $media) {
        $translation = $this->entityRepository->getTranslationFromContext($media);
        if (AppMedia::access($translation, $this->currentUser)->isAllowed()) {
          $options[$id] = Html::escape($translation->label() ?? '');
        }
      }
    }
    return $options;
  }

  /**
   * Applies the suggestion limit after access checks.
   */
  private function matches(?string $match, string $operator, int $limit = 0): \Generator {
    if (!$this->currentUser->hasPermission('configure interactive application placements')) {
      return;
    }
    $query = $this->buildEntityQuery($match, $operator);
    $offset = 0;
    $shown = 0;
    do {
      $ids = $query->range($offset, 25)->execute();
      foreach ($this->accessible($ids) as $id => $label) {
        yield $id => $label;
        if ($limit > 0 && ++$shown >= $limit) {
          return;
        }
      }
      $offset += 25;
    } while (count($ids) === 25);
  }

  /**
   * {@inheritdoc}
   */
  public function getReferenceableEntities($match = NULL, $match_operator = 'CONTAINS', $limit = 0) {
    $matches = iterator_to_array($this->matches($match, $match_operator, $limit));
    return $matches ? ['visualizations_app' => $matches] : [];
  }

  /**
   * {@inheritdoc}
   */
  public function validateReferenceableEntities(array $ids) {
    return array_keys($this->accessible(parent::validateReferenceableEntities($ids)));
  }

  /**
   * {@inheritdoc}
   */
  public function countReferenceableEntities($match = NULL, $match_operator = 'CONTAINS') {
    return iterator_count($this->matches($match, $match_operator));
  }

}
