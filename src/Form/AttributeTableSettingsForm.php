<?php

declare(strict_types=1);

namespace Drupal\visualizations\Form;

use Drupal\Core\Form\ConfigFormBase;
use Drupal\Core\Form\FormStateInterface;

/**
 * Configures how much scanned dBASE data authors can load into a draft.
 */
final class AttributeTableSettingsForm extends ConfigFormBase {

  private const CONFIG = 'visualizations.attribute_table.settings';

  /**
   * Minimum, maximum and default for each input on this form.
   *
   * Deployments can have their own values outside the form's ranges.
   */
  private const LIMITS = [
    'max_rows' => [1, 2000, 500],
    'max_columns' => [1, 64, 32],
    'max_field_length' => [1, 254, 254],
    'max_file_bytes' => [65, 4194304, 1048576],
  ];

  /**
   * {@inheritdoc}
   */
  public function getFormId(): string {
    return 'visualizations_attribute_table_settings';
  }

  /**
   * {@inheritdoc}
   */
  protected function getEditableConfigNames(): array {
    return [self::CONFIG];
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state): array {
    $form = parent::buildForm($form, $form_state);
    $form['intro'] = [
      '#markup' => $this->t('<p>Set limits for drafting accessible tables from the scanned dBASE (.dbf) file in a shapefile package. Files that exceed a limit are rejected. Existing tables and package upload limits stay unchanged.</p>'),
    ];
    $fields = [
      'max_rows' => [
        $this->t('Maximum rows'),
        $this->t('The draft check counts all records, including rows marked as deleted. Authors can still inspect field names before drafting.'),
      ],
      'max_columns' => [
        $this->t('Maximum columns'),
        $this->t('Count every field in the file, including fields the author leaves out of the draft.'),
      ],
      'max_field_length' => [
        $this->t('Maximum field width in bytes'),
        $this->t('A character can use more than one byte. The reader accepts fields up to 254 bytes, even if a site override sets a higher limit.'),
      ],
      'max_file_bytes' => [
        $this->t('Maximum DBF size in bytes'),
        $this->t('Use the uncompressed file size, including the header. One MiB is 1,048,576 bytes.'),
      ],
    ];

    $config = $this->configFactory()->get(self::CONFIG);
    $editable = FALSE;
    foreach (self::LIMITS as $key => [$min, $max, $default]) {
      [$title, $description] = $fields[$key];
      $value = $config->get($key) ?? $default;
      $override = $config->hasOverrides($key);
      $outside = !is_int($value) || $value < $min || $value > $max;
      $detail = $this->t('Enter a whole number from @min to @max. The default is @default.', [
        '@min' => $min,
        '@max' => $max,
        '@default' => $default,
      ]);
      if ($override) {
        $detail = $this->t('A configuration override sets this value to @value. You cannot change it here.', [
          '@value' => (int) $value,
        ]);
      }
      elseif ($outside) {
        $detail .= ' ' . $this->t('The saved value is @value. Leave this field blank to keep it or enter a value in the range shown.', [
          '@value' => (int) $value,
        ]);
      }
      $form[$key] = [
        '#type' => 'number',
        '#title' => $title,
        '#description' => $description . ' ' . $detail,
        '#default_value' => $outside && !$override ? NULL : (int) $value,
        '#min' => $override ? NULL : $min,
        '#max' => $override ? NULL : $max,
        '#step' => 1,
        '#disabled' => $override,
        '#required' => !$outside && !$override,
      ];
      $editable = $editable || !$override;
    }
    $form['actions']['submit']['#access'] = $editable;
    return $form;
  }

  /**
   * {@inheritdoc}
   */
  public function validateForm(array &$form, FormStateInterface $form_state): void {
    parent::validateForm($form, $form_state);
    foreach (self::LIMITS as $key => [$min, $max]) {
      $value = $form_state->getValue($key);
      if ($form[$key]['#disabled'] || (($value === '' || $value === NULL) && !$form[$key]['#required'])) {
        continue;
      }
      // Reject scientific notation and fractions before casting to integers.
      if (!is_scalar($value) || !preg_match('/^[0-9]+$/D', (string) $value) || $value < $min || $value > $max) {
        $form_state->setErrorByName($key, $this->t('Enter a whole number from @min to @max for @field.', [
          '@min' => $min,
          '@max' => $max,
          '@field' => $form[$key]['#title'],
        ]));
      }
    }
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state): void {
    $effective = $this->configFactory()->get(self::CONFIG);
    $config = $this->configFactory()->getEditable(self::CONFIG);
    foreach (array_keys(self::LIMITS) as $key) {
      $value = $form_state->getValue($key);
      if ($effective->hasOverrides($key) || $form[$key]['#disabled'] || $value === '' || $value === NULL) {
        continue;
      }
      $config->set($key, (int) $value);
    }
    if ($config->getRawData() !== $config->getOriginal('', FALSE)) {
      $config->save();
    }
    parent::submitForm($form, $form_state);
  }

}
