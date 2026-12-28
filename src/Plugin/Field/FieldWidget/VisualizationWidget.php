<?php

namespace Drupal\visualizations\Plugin\Field\FieldWidget;

use Drupal\Core\Field\Attribute\FieldWidget;
use Drupal\Core\Field\FieldItemListInterface;
use Drupal\Core\Field\WidgetBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\visualizations\Catalog;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\Validator\ConstraintViolationInterface;

/**
 * Gives editors approved choices grouped by provider.
 */
#[FieldWidget(
  id: 'visualization',
  label: new TranslatableMarkup('Visualization library'),
  field_types: ['visualization'],
)]
final class VisualizationWidget extends WidgetBase {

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
  public function formElement(FieldItemListInterface $items, $delta, array $element, array &$form, FormStateInterface $form_state): array {
    $options = $this->catalog->options();
    $current = $items[$delta]->value ?? '';
    // Keep a revoked reference editable without losing the alternative.
    if ($current && !isset(array_merge(...array_values($options))[$current])) {
      $options[$current] = $this->t('Unavailable item — choose a replacement');
    }
    $element['#type'] = 'fieldset';
    $element['value'] = [
      '#type' => 'select',
      '#title' => $this->t('Approved visualization'),
      '#options' => $options,
      '#empty_option' => $this->t('- Select an item -'),
      '#default_value' => $current,
      '#required' => $element['#required'],
      '#description' => $options ? $this->t('Only items approved by a provider are available.') : $this->t('Ask a site administrator to enable a provider and approve an item.'),
    ];
    $element['alternative'] = [
      '#type' => 'textarea',
      '#title' => $this->t('Text alternative'),
      '#description' => $this->t('Describe the key findings in plain text. Include a nearby table or download for detailed values.'),
      '#default_value' => $items[$delta]->alternative ?? '',
      '#required' => $element['#required'],
      '#rows' => 3,
    ];
    $element['loading'] = [
      '#type' => 'select',
      '#title' => $this->t('Load interactive content'),
      '#options' => [
        'inherit' => $this->t('Use provider settings'),
        'request' => $this->t('When the visitor requests it'),
        'immediate' => $this->t('When the page opens'),
      ],
      '#default_value' => $items[$delta]->loading ?? 'inherit',
      '#description' => $this->t('Loading on request can save data and delay contact with external services.'),
    ];
    return $element;
  }

  /**
   * {@inheritdoc}
   */
  public function errorElement(array $element, ConstraintViolationInterface $error, array $form, FormStateInterface $form_state): array {
    // Mark the control that needs attention instead of the whole group.
    $property = explode('.', $error->getPropertyPath())[1] ?? '';
    return $element[$property] ?? $element;
  }

}
