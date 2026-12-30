<?php

declare(strict_types=1);

namespace Drupal\visualizations;

use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Extension\ModuleHandlerInterface;
use Drupal\Core\Link;
use Drupal\Core\Session\AccountInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\Core\Url;

/**
 * Points model authors to their site's optional Media editors.
 */
final class ModelAuthoring {

  use StringTranslationTrait;

  /**
   * Constructs the authoring guide.
   */
  public function __construct(
    private readonly ModuleHandlerInterface $modules,
    private readonly EntityTypeManagerInterface $entities,
    private readonly AccountInterface $account,
  ) {}

  /**
   * Lists only editors available to the current author.
   */
  public function choices(): array {
    $items = [];
    if ($this->modules->moduleExists('models_3d_library') && $this->canAdd('model', 'file')) {
      $items[] = $this->option('model', $this->t('Add a 3D model'), $this->t('Upload a single model file to reuse on several pages.'));
    }
    if ($this->modules->moduleExists('models_3d_scene') && $this->account->hasPermission('assemble 3d scenes')
      && $this->canAdd('model_scene', 'models_3d_scene')) {
      $items[] = $this->option('model_scene', $this->t('Assemble a 3D scene'), $this->t('Combine OBJ or STL parts from a ZIP or existing Media.'));
    }
    return $items ? [
      '#theme' => 'item_list',
      '#title' => $this->t('Create reusable 3D Media'),
      '#items' => $items,
      '#cache' => ['max-age' => 0],
    ] : [];
  }

  /**
   * A removed or repurposed bundle must not expose an unrelated editor.
   */
  private function canAdd(string $bundle, string $source): bool {
    $type = $this->entities->getStorage('media_type')->load($bundle);
    return $type && $type->get('source') === $source
      && Url::fromRoute('entity.media.add_form', ['media_type' => $bundle])->access($this->account);
  }

  /**
   * Keeps translated link and explanation separate from the destination.
   */
  private function option(string $bundle, TranslatableMarkup $label, TranslatableMarkup $description): array {
    return [
      'link' => Link::createFromRoute($label, 'entity.media.add_form', ['media_type' => $bundle])->toRenderable(),
      'description' => ['#plain_text' => ' ' . $description],
    ];
  }

}
