<?php

declare(strict_types=1);

namespace Drupal\visualizations_package;

use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Extension\ModuleUninstallValidatorInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;

/**
 * Keeps the download and provenance checks active while files remain.
 */
final class UninstallValidator implements ModuleUninstallValidatorInterface {

  use StringTranslationTrait;

  /**
   * Constructs a package uninstall validator.
   */
  public function __construct(private readonly EntityTypeManagerInterface $entities) {}

  /**
   * {@inheritdoc}
   */
  public function validate($module): array {
    if ($module !== 'visualizations_package') {
      return [];
    }
    $query = $this->entities->getStorage('file')->getQuery()->accessCheck(FALSE);
    $query->condition($query->orConditionGroup()
      ->condition('uri', 'private://visualization-intake/', 'STARTS_WITH')
      ->condition('uri', 'private://visualization-packages/', 'STARTS_WITH'));
    return $query->range(0, 1)->execute()
      ? [(string) $this->t('Migrate retained packages and clear temporary uploads before uninstalling')]
      : [];
  }

}
