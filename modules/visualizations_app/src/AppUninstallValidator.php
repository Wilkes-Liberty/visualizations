<?php

declare(strict_types=1);

namespace Drupal\visualizations_app;

use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Extension\ModuleUninstallValidatorInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;

/**
 * Protects saved applications and fields reused on other Media types.
 */
final class AppUninstallValidator implements ModuleUninstallValidatorInterface {

  /**
   * Constructs the uninstall validator.
   */
  public function __construct(
    private readonly EntityTypeManagerInterface $entityTypeManager,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function validate($module): array {
    if ($module !== 'visualizations_app') {
      return [];
    }
    // Check the bundle directly so drafts and orphaned records also count.
    if ($this->entityTypeManager->getStorage('media')->getQuery()
      ->accessCheck(FALSE)
      ->condition('bundle', 'visualizations_app')
      ->range(0, 1)
      ->execute()) {
      return [(string) new TranslatableMarkup('Migrate or delete all interactive application Media items, including drafts, before uninstalling Interactive applications')];
    }
    $ids = array_map(static fn(string $field): string => 'media.' . $field, AppMedia::PACKAGE_FIELDS);
    $storage = $this->entityTypeManager->getStorage('field_storage_config');
    foreach ($storage->loadMultiple($ids) as $field) {
      if (array_diff($field->getBundles(), ['visualizations_app'])) {
        return [(string) new TranslatableMarkup('Migrate the application fields used on other Media types and remove them from those types before uninstalling Interactive applications')];
      }
    }
    return [];
  }

}
