<?php

namespace Drupal\visualizations\Plugin\Field\FieldFormatter;

use Drupal\Core\Field\Attribute\FieldFormatter;
use Drupal\Core\Field\FieldItemListInterface;
use Drupal\Core\Field\FormatterBase;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\visualizations\Catalog;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Delegates rendering to the approved provider.
 */
#[FieldFormatter(
  id: 'visualization',
  label: new TranslatableMarkup('Visualization'),
  field_types: ['visualization'],
)]
final class VisualizationFormatter extends FormatterBase {

  /**
   * The visualization catalog.
   */
  protected Catalog $catalog;

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container, array $configuration, $plugin_id, $plugin_definition): static {
    $plugin = parent::create($container, $configuration, $plugin_id, $plugin_definition);
    $plugin->catalog = $container->get('visualizations.catalog');
    return $plugin;
  }

  /**
   * {@inheritdoc}
   */
  public function viewElements(FieldItemListInterface $items, $langcode): array {
    $elements = [];
    foreach ($items as $delta => $item) {
      $values = $item->getValue();
      $elements[$delta] = $this->catalog->render($values['value'], $values['alternative'] ?? '', $values['loading'] ?? 'inherit');
    }
    return $elements;
  }

}
