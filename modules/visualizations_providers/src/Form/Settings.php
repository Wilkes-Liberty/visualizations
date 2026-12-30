<?php

declare(strict_types=1);

namespace Drupal\visualizations_providers\Form;

use Drupal\Core\Form\ConfigFormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Link;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\visualizations_providers\PublicItem;

/**
 * Lets a trusted administrator review one public item at a time.
 */
final class Settings extends ConfigFormBase {

  /**
   * {@inheritdoc}
   */
  public function getFormId(): string {
    return 'visualizations_providers_settings';
  }

  /**
   * {@inheritdoc}
   */
  protected function getEditableConfigNames(): array {
    return ['visualizations_providers.settings'];
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state): array {
    $items = $this->config('visualizations_providers.settings')->get('items');
    $route = 'visualizations_providers.settings';
    $form['#attached']['library'][] = 'visualizations/admin_table';
    $form['catalog'] = [
      '#type' => 'container',
      '#attributes' => [
        'class' => ['visualizations-table-scroll'],
        'role' => 'region',
        'aria-label' => $this->t('Approved visualizations'),
        'tabindex' => 0,
      ],
      'table' => [
        '#type' => 'table',
        '#header' => [$this->t('Title'), $this->t('Status'), $this->t('Action')],
        '#empty' => $this->t('Add your first public visualization below.'),
      ],
    ];
    foreach ($items as $key => $item) {
      $form['catalog']['table']['#rows'][] = [
        ['data' => ['#plain_text' => $item['title']]],
        PublicItem::approved($key, $item) ? $this->t('Approved') : $this->t('Unavailable'),
        Link::createFromRoute($this->t('Review @id', ['@id' => $key]), $route, [], ['query' => ['item' => $key]]),
      ];
    }
    $id = $this->getRequest()->query->get('item', '');
    $current = $items[$id] ?? [];
    if ($current) {
      $form['add'] = Link::createFromRoute($this->t('Add another visualization'), $route)->toRenderable();
    }
    $form['id'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Machine name'),
      '#required' => TRUE,
      '#maxlength' => 64,
      '#description' => $this->t('Start with a lowercase letter. Use lowercase letters, numbers and underscores. @placements keep this identifier.', [
        '@placements' => $this->t('Placements'),
      ]),
      '#default_value' => $current ? $id : '',
      '#disabled' => (bool) $current,
    ];
    $form['kind'] = [
      '#type' => 'select',
      '#title' => $this->t('Provider'),
      '#required' => TRUE,
      '#options' => [
        'chart' => $this->t('Local bar chart and data table'),
        'tableau' => $this->t('Tableau Public'),
        'powerbi' => $this->t('Microsoft Power BI (Publish to web)'),
        'leaflet' => $this->t('Leaflet'),
        'maplibre' => $this->t('MapLibre GL JS'),
      ],
      '#default_value' => $current['kind'] ?? 'chart',
      '#description' => $this->t('Choose how visitors will see this item. Local bar charts need no extra library. Tableau Public and Microsoft Power BI open an external report after the visitor opts in. Leaflet and MapLibre maps use local PNG tiles and a local map library.'),
    ];
    $form['title'] = [
      '#title' => $this->t('Title'),
      '#required' => TRUE,
      '#description' => $this->t('Public heading shown with the visualization. Use at most 255 characters of plain text, with no angle brackets. Example: North trail distances.'),
    ];
    $form['attribution'] = [
      '#title' => $this->t('Source and attribution'),
      '#required' => TRUE,
      '#description' => $this->t('Identify the data owner, date and license. Include any required map credits. Use plain text.'),
    ];
    $chart = ['visible' => [':input[name="kind"]' => ['value' => 'chart']]];
    $form['unit'] = [
      '#title' => $this->t('Chart unit'),
      '#states' => $chart,
      '#description' => $this->t('Unit for the chart values, such as km, % or counts. Required for local bar charts. Use at most 255 characters of plain text, with no angle brackets.'),
    ];
    $lines = [];
    foreach ($current['rows'] ?? [] as $row) {
      $lines[] = $row['label'] . '|' . $row['value'];
    }
    $form['observations'] = [
      '#type' => 'textarea',
      '#title' => $this->t('Chart data'),
      '#description' => $this->t('Enter up to 50 distinct categories, one per line, for example North|10.5. Use nonnegative decimal values with at most 12 integer digits and 8 decimal places.'),
      '#default_value' => implode("\n", $lines),
      '#states' => $chart,
    ];
    $form['source'] = [
      '#title' => $this->t('Public report URL'),
      '#maxlength' => 1100,
      '#description' => $this->t('Use https://public.tableau.com/views/Workbook/View or https://app.powerbi.com/view?r=PUBLIC_CODE. Omit other parameters. Never enter sign-in links or access tokens.'),
      '#states' => ['visible' => [':input[name="kind"]' => [['value' => 'tableau'], ['value' => 'powerbi']]]],
    ];
    $form['match_legacy'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Offer exact matches of this report for individual review in Content Doctor'),
      '#description' => $this->t('This does not change any content. Confirm each time you approve a report.'),
      '#states' => $form['source']['#states'],
    ];
    $form['source_url'] = [
      '#title' => $this->t('Map source link'),
      '#description' => $this->t('Optional. Link the source credit to a public HTTPS page about the data or its license. Omit credentials, ports, queries and fragments.'),
    ];
    $form['tiles'] = [
      '#title' => $this->t('Local tile directory'),
      '#description' => $this->t('Use a public path such as /tiles/streets below the site root. Supply local PNG tiles and install the corresponding map library as described in the README.'),
    ];
    $form['latitude'] = [
      '#title' => $this->t('Latitude'),
      '#description' => $this->t('Initial map latitude in decimal degrees from −85 to 85, with up to eight decimal places. Example: 37.7749.'),
    ];
    $form['longitude'] = [
      '#title' => $this->t('Longitude'),
      '#description' => $this->t('Initial map longitude in decimal degrees from −180 to 180, with up to eight decimal places. Example: −122.4194.'),
    ];
    $form['zoom'] = [
      '#title' => $this->t('Zoom'),
      '#description' => $this->t('Initial map zoom as a whole number from 0 (world) to 18 (street). Example: 12.'),
    ];
    foreach (['source_url', 'tiles', 'latitude', 'longitude', 'zoom'] as $key) {
      $form[$key]['#states']['visible'][':input[name="kind"]'] = [['value' => 'leaflet'], ['value' => 'maplibre']];
    }
    foreach (['title', 'attribution', 'unit', 'source', 'source_url', 'tiles', 'latitude', 'longitude', 'zoom'] as $key) {
      $form[$key] += [
        '#type' => 'textfield',
        '#default_value' => $current[$key] ?? '',
        '#maxlength' => 255,
      ];
    }
    $form['approved'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('I verified the data is public, licensed for reuse and suitable for all visitors. Approve every placement.'),
      '#description' => $this->t('Confirm approval each time you save. Leave unchecked to withdraw this item everywhere and show only the text alternative. Only enter public data, even for unavailable items.'),
    ];
    return parent::buildForm($form, $form_state);
  }

  /**
   * {@inheritdoc}
   */
  public function validateForm(array &$form, FormStateInterface $form_state): void {
    parent::validateForm($form, $form_state);
    $values = $form_state->getValues();
    $id = $values['id'];
    $items = $this->config('visualizations_providers.settings')->get('items');
    if (!PublicItem::validId($id) || (isset($items[$id]) && !$form['id']['#disabled'])) {
      $form_state->setErrorByName('id', $this->t('The Machine name field must be a unique identifier that starts with a lowercase letter and uses only lowercase letters, numbers and underscores.'));
    }
    $item = [
      'kind' => $values['kind'],
      'title' => trim($values['title']),
      'attribution' => trim($values['attribution']),
      'approved' => (bool) $values['approved'],
    ];
    if ($item['kind'] === 'chart') {
      $item['unit'] = trim($values['unit']);
      foreach (preg_split('/\R/', trim($values['observations']), 51) as $line) {
        [$label, $value] = array_pad(explode('|', $line, 2), 2, '');
        $item['rows'][] = ['label' => trim($label), 'value' => trim($value)];
      }
    }
    elseif (isset(PublicItem::MAPS[$item['kind']])) {
      $source_url = trim($values['source_url'] ?? '');
      if ($source_url !== '') {
        $item['source_url'] = $source_url;
      }
      foreach (['tiles', 'latitude', 'longitude'] as $key) {
        $item[$key] = trim($values[$key]);
      }
      if (preg_match('/^\d{1,2}$/D', trim($values['zoom']))) {
        $item['zoom'] = (int) $values['zoom'];
      }
    }
    else {
      $item['source'] = trim($values['source']);
      $item['match_legacy'] = $item['approved'] && !empty($values['match_legacy']);
    }
    if ($field = PublicItem::invalidField($item)) {
      $form_state->setErrorByName($field, $this->fieldError($field));
    }
    $form_state->set('reviewed_item', $item);
  }

  /**
   * Names the exact form element that failed public-item validation.
   */
  private function fieldError(string $field): TranslatableMarkup {
    return match ($field) {
      'kind' => $this->t('The Provider field must be one of the listed visualization types.'),
      'title' => $this->t('The Title field must be a single line of plain text of at most 255 characters, without angle brackets.'),
      'attribution' => $this->t('The Source and attribution field must be a single line of plain text of at most 255 characters, without angle brackets.'),
      'unit' => $this->t('The Chart unit field must be a short plain-text unit such as km or %. Use at most 255 characters, without angle brackets.'),
      'observations' => $this->t('The Chart data field must list one to 50 distinct categories and values, one per line. Use the format North|10.5.'),
      'source' => $this->t('The Public report URL field must match the selected provider. Remove extra parameters.'),
      'source_url' => $this->t('Enter a public HTTPS page in Map source link without credentials, a port, a query or a fragment. You can also leave it blank.'),
      'tiles' => $this->t('The Local tile directory field must be a path such as /tiles/streets with one to four directory names containing only letters, numbers, underscores or hyphens.'),
      'latitude' => $this->t('The Latitude field must be a decimal degree from −85 to 85 with up to eight decimal places. Example: 37.7749.'),
      'longitude' => $this->t('The Longitude field must be a decimal degree from −180 to 180 with up to eight decimal places. Example: −122.4194.'),
      'zoom' => $this->t('The Zoom field must be a whole number from 0 (world) to 18 (street). Example: 12.'),
      default => throw new \InvalidArgumentException($field),
    };
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state): void {
    $this->config('visualizations_providers.settings')
      ->set('items.' . $form_state->getValue('id'), $form_state->get('reviewed_item'))
      ->save();
    $form_state->setRedirect('visualizations_providers.settings');
    parent::submitForm($form, $form_state);
  }

}
