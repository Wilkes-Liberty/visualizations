<?php

declare(strict_types=1);

namespace Drupal\visualizations_providers\Plugin\Block;

use Drupal\Core\Block\Attribute\Block;
use Drupal\Core\Block\BlockBase;
use Drupal\Core\Cache\Cache;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Plugin\ContainerFactoryPluginInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\visualizations\DataProviderInterface;
use Drupal\visualizations_providers\PublicItem;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Resolves public data on every build, including direct block placements.
 */
#[Block(
  id: 'public_visualization',
  admin_label: new TranslatableMarkup('Approved chart, map or report'),
  category: new TranslatableMarkup('Visualizations'),
)]
final class PublicVisualization extends BlockBase implements ContainerFactoryPluginInterface, DataProviderInterface {

  /**
   * Constructs the provider.
   */
  public function __construct(array $configuration, $plugin_id, $plugin_definition, protected ConfigFactoryInterface $settings, protected string $root) {
    parent::__construct($configuration, $plugin_id, $plugin_definition);
  }

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container, array $configuration, $plugin_id, $plugin_definition): static {
    return new static($configuration, $plugin_id, $plugin_definition, $container->get('config.factory'), $container->getParameter('app.root'));
  }

  /**
   * {@inheritdoc}
   */
  public function getCacheTags(): array {
    return Cache::mergeTags(parent::getCacheTags(), ['config:visualizations_providers.settings']);
  }

  /**
   * {@inheritdoc}
   */
  public function getCacheContexts(): array {
    return Cache::mergeContexts(parent::getCacheContexts(), ['languages:language_interface']);
  }

  /**
   * {@inheritdoc}
   */
  public function defaultConfiguration(): array {
    return ['item' => '', 'alternative' => ''];
  }

  /**
   * {@inheritdoc}
   */
  public function blockForm($form, FormStateInterface $form_state): array {
    $options = [];
    foreach ((array) $this->settings->get('visualizations_providers.settings')->get('items') as $id => $item) {
      if (PublicItem::approved($id, $item)) {
        $options[$id] = $item['title'];
      }
    }
    natcasesort($options);
    $form['item'] = [
      '#type' => 'select',
      '#title' => $this->t('Approved visualization'),
      '#options' => $options,
      '#required' => TRUE,
      '#default_value' => $this->configuration['item'],
      '#description' => $options ? $this->t('Maps and reports always require visitor activation.') : $this->t('Ask an administrator to approve an item under Configuration → Media → Public charts, maps and reports.'),
    ];
    $form['alternative'] = [
      '#type' => 'textarea',
      '#title' => $this->t('Text alternative'),
      '#default_value' => $this->configuration['alternative'],
      '#required' => TRUE,
      '#description' => $this->t('Summarize the main findings in plain text. Include an accessible data table or download nearby for complex reports and maps.'),
    ];
    return $form;
  }

  /**
   * {@inheritdoc}
   */
  public function blockValidate($form, FormStateInterface $form_state): void {
    $text = trim($form_state->getValue('alternative'));
    if ($text === '' || strip_tags($text) !== $text) {
      $form_state->setErrorByName('alternative', $this->t('The Text alternative field must be a plain-text summary without HTML.'));
    }
  }

  /**
   * {@inheritdoc}
   */
  public function blockSubmit($form, FormStateInterface $form_state): void {
    $this->configuration['item'] = $form_state->getValue('item');
    $this->configuration['alternative'] = trim($form_state->getValue('alternative'));
  }

  /**
   * Projects only the settings needed for the selected provider.
   *
   * @return array{kind: 'chart', title: string, attribution: string, unit: string, rows: array}|array{kind: 'leaflet'|'maplibre', title: string, attribution: string, tiles: string, source_url?: string, latitude: string, longitude: string, zoom: int}|array{kind: 'tableau'|'powerbi', title: string, attribution: string, source: string}|null
   *   Public fields for the item, or NULL if unavailable.
   */
  public function publicData(): ?array {
    $id = $this->configuration['item'];
    $items = $this->settings->get('visualizations_providers.settings')->get('items');
    $item = is_string($id) ? ($items[$id] ?? NULL) : NULL;
    if (!PublicItem::approved($id, $item)) {
      return NULL;
    }
    $data = array_intersect_key($item, array_flip(['title', 'kind', 'attribution']));
    if ($item['kind'] === 'chart') {
      $data['unit'] = $item['unit'];
      foreach ($item['rows'] as $row) {
        $data['rows'][] = ['label' => $row['label'], 'value' => $row['value']];
      }
      return $data;
    }
    if (isset(PublicItem::MAPS[$item['kind']])) {
      return $data + array_intersect_key($item, array_flip(['latitude', 'longitude', 'tiles', 'zoom', 'source_url']));
    }
    return $data + ['source' => $item['source']];
  }

  /**
   * {@inheritdoc}
   */
  public function build(): array {
    $text = trim($this->configuration['alternative']);
    $item = $this->publicData();
    if ($text === '' || strip_tags($text) !== $text || !$item) {
      return ['#plain_text' => $text];
    }

    $build = [
      '#theme' => 'public_visualization',
      '#item' => $item,
      '#alternative' => $text,
    ];
    if ($item['kind'] === 'chart') {
      $maximum = max(array_column($item['rows'], 'value'));
      $build['#maximum'] = (float) $maximum > 0 ? $maximum : 1;
      return $build;
    }

    $sdk = PublicItem::MAPS[$item['kind']] ?? NULL;
    if ($sdk && (!is_file("$this->root/$sdk.js") || !is_file("$this->root/$sdk.css"))) {
      return $build;
    }
    $build['#available'] = TRUE;
    $build['#attached']['library'][] = 'visualizations_providers/viewer';
    return $build;
  }

}
