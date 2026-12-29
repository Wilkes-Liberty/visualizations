<?php

declare(strict_types=1);

namespace Drupal\visualizations\Form;

use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\File\FileSystemInterface;
use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\file\FileInterface;
use Drupal\visualizations\AttributeTableDraftInterface;
use Drupal\visualizations\DbfLimitException;
use Drupal\visualizations\DbfReaderInterface;
use Drupal\visualizations\MalformedDbfException;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Lets an author choose DBF fields and save an unpublished accessible table.
 */
final class AttributeTableDraftForm extends FormBase {

  /**
   * Constructs the field-selection form.
   */
  public function __construct(
    protected DbfReaderInterface $dbfReader,
    protected AttributeTableDraftInterface $tableDrafts,
    protected FileSystemInterface $fileSystem,
    protected EntityTypeManagerInterface $entities,
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): static {
    return new static(
      $container->get('visualizations.dbf_reader'),
      $container->get('visualizations.attribute_table_draft'),
      $container->get('file_system'),
      $container->get('entity_type.manager'),
    );
  }

  /**
   * {@inheritdoc}
   */
  public function getFormId(): string {
    return 'visualizations_attribute_table_draft';
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state, ?FileInterface $file = NULL): array {
    $form['#cache']['max-age'] = 0;
    if (!$file instanceof FileInterface) {
      $form['missing'] = [
        '#plain_text' => $this->t('This form needs a scanned dBASE attribute file.'),
      ];
      return $form;
    }
    $form_state->set('fid', (int) $file->id());
    try {
      $fields = $this->dbfReader->describe($this->localPath($file));
    }
    catch (MalformedDbfException | DbfLimitException) {
      $form['error'] = [
        '#plain_text' => $this->t('The attribute table could not be read. Use a scanned dBASE file with supported fields, within the configured size and row limits.'),
      ];
      return $form;
    }
    $options = [];
    foreach ($fields as $field) {
      $options[$field['name']] = $field['name'] . ' (' . $field['type'] . ')';
    }
    $form['columns'] = [
      '#type' => 'checkboxes',
      '#title' => $this->t('Attribute fields to include'),
      '#description' => $this->t('Choose one or more fields from the scanned attribute table. Each selected field becomes a column. The draft is saved unpublished so a reviewer can check it before publication.'),
      '#options' => $options,
      '#required' => TRUE,
      '#required_error' => $this->t('Select at least one attribute field to include as a column.'),
    ];
    $form['caption'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Table caption'),
      '#description' => $this->t('A short visible title for the table. Screen readers announce this caption with the table.'),
      '#required' => TRUE,
      '#required_error' => $this->t('Enter a table caption.'),
      '#maxlength' => 255,
    ];
    $form['summary'] = [
      '#type' => 'textarea',
      '#title' => $this->t('Table summary'),
      '#description' => $this->t('Describe how to read the table for people using a screen reader. Include the source and what each column means. This summary is stored with the unpublished draft and is never published automatically.'),
      '#required' => TRUE,
      '#required_error' => $this->t('Enter a table summary for screen readers.'),
      '#maxlength' => 2000,
    ];
    $form['actions'] = ['#type' => 'actions'];
    $form['actions']['submit'] = [
      '#type' => 'submit',
      '#value' => $this->t('Save unpublished draft'),
    ];
    return $form;
  }

  /**
   * {@inheritdoc}
   */
  public function validateForm(array &$form, FormStateInterface $form_state): void {
    $columns = $this->selectedColumns($form_state);
    if ($columns === []) {
      $form_state->setErrorByName('columns', $this->t('Select at least one attribute field to include as a column.'));
    }
    if (!trim((string) $form_state->getValue('caption'))) {
      $form_state->setErrorByName('caption', $this->t('Enter a table caption.'));
    }
    if (!trim((string) $form_state->getValue('summary'))) {
      $form_state->setErrorByName('summary', $this->t('Enter a table summary for screen readers.'));
    }
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state): void {
    $fid = (int) $form_state->get('fid');
    $file = $this->entities->getStorage('file')->load($fid);
    if (!$file instanceof FileInterface) {
      $this->messenger()->addError($this->t('The attribute file is no longer available. Upload and scan it again.'));
      return;
    }
    try {
      $table = $this->dbfReader->read($this->localPath($file), $this->selectedColumns($form_state));
      $entity = $this->tableDrafts->saveDraft(
        $table,
        (string) $form_state->getValue('caption'),
        (string) $form_state->getValue('summary'),
        $this->currentUser(),
      );
    }
    catch (MalformedDbfException | DbfLimitException | \RuntimeException) {
      $this->messenger()->addError($this->t('The attribute table could not be saved. Check the scanned file, selected fields and draft permissions, then try again. No table was published.'));
      $form_state->setRebuild();
      return;
    }
    $this->messenger()->addStatus($this->t('Saved an unpublished data table for review.'));
    $form_state->setRedirect('entity.visualization_attribute_table.canonical', [
      'visualization_attribute_table' => $entity->id(),
    ]);
  }

  /**
   * Returns checked field names in the order they were listed.
   *
   * @return list<string>
   *   Selected machine names.
   */
  private function selectedColumns(FormStateInterface $form_state): array {
    $selected = [];
    foreach ((array) $form_state->getValue('columns') as $name => $value) {
      if (is_string($name) && $name !== '' && $value !== 0 && $value !== '0' && $value !== NULL && $value !== FALSE) {
        $selected[] = $name;
      }
    }
    return $selected;
  }

  /**
   * Resolves a private managed file to a local path the reader will accept.
   */
  private function localPath(FileInterface $file): string {
    $uri = (string) $file->getFileUri();
    $path = $this->fileSystem->realpath($uri);
    if (!is_string($path) || $path === '' || str_contains($path, '://')) {
      throw new MalformedDbfException('The attribute table is not a readable local file.');
    }
    return $path;
  }

}
