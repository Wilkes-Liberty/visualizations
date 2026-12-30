<?php

declare(strict_types=1);

namespace Drupal\visualizations_package\Form;

use Drupal\Component\Datetime\TimeInterface;
use Drupal\content_moderation\ContentModerationState;
use Drupal\content_moderation\ModerationInformationInterface;
use Drupal\content_moderation\StateTransitionValidationInterface;
use Drupal\Core\Datetime\DateFormatterInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\File\Exception\FileExistsException;
use Drupal\Core\File\FileExists;
use Drupal\Core\File\FileSystemInterface;
use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\KeyValueStore\KeyValueFactoryInterface;
use Drupal\Core\Lock\LockBackendInterface;
use Drupal\Core\StreamWrapper\StreamWrapperManager;
use Drupal\Core\Url;
use Drupal\file\FileInterface;
use Drupal\file\FileRepositoryInterface;
use Drupal\media\MediaInterface;
use Drupal\upload_guard\PackageInspector;
use Drupal\upload_guard\UnsupportedMemberException;
use Drupal\visualizations\AttributeTableDraftInterface;
use Drupal\visualizations\DbfLimitException;
use Drupal\visualizations\DbfReaderInterface;
use Drupal\visualizations\MalformedDbfException;
use Drupal\visualizations\ModelAuthoring;
use Drupal\visualizations_package\InspectionQueue;
use Drupal\visualizations_package\MissingComponentsException;
use Drupal\visualizations_package\ReviewedPackage;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Reviews private packages and creates a moderated revision on confirmation.
 */
final class ImportForm extends FormBase {

  private const OUTPUT = 'private://visualization-packages';

  /**
   * Constructs the package form.
   */
  public function __construct(
    protected EntityTypeManagerInterface $entities,
    protected PackageInspector $inspector,
    protected ModerationInformationInterface $moderation,
    protected StateTransitionValidationInterface $transitions,
    protected FileSystemInterface $files,
    protected FileRepositoryInterface $repository,
    protected LockBackendInterface $lock,
    protected KeyValueFactoryInterface $records,
    protected InspectionQueue $queue,
    protected TimeInterface $clock,
    protected DateFormatterInterface $dates,
    protected ReviewedPackage $review,
    protected DbfReaderInterface $dbfReader,
    protected AttributeTableDraftInterface $tableDrafts,
    protected ModelAuthoring $models,
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): static {
    return new static(
      $container->get('entity_type.manager'),
      $container->get('upload_guard.package'),
      $container->get('content_moderation.moderation_information'),
      $container->get('content_moderation.state_transition_validation'),
      $container->get('file_system'),
      $container->get('file.repository'),
      $container->get('lock'),
      $container->get('keyvalue'),
      $container->get('visualizations_package.inspections'),
      $container->get('datetime.time'),
      $container->get('date.formatter'),
      $container->get('visualizations_package.review'),
      $container->get('visualizations.dbf_reader'),
      $container->get('visualizations.attribute_table_draft'),
      $container->get('visualizations.model_authoring'),
    );
  }

  /**
   * {@inheritdoc}
   */
  public function getFormId(): string {
    return 'visualizations_package_import';
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state): array {
    $form['#cache']['max-age'] = 0;
    $form['#attributes']['class'][] = 'visualizations-package-import';
    $form['#attached']['library'][] = 'visualizations_package/import';
    $preview = $form_state->get('preview');
    if (!$preview && ($job = $this->queue->status())) {
      // Bind submit and cancel to the exact request visible to the author.
      $form_state->set('job', array_intersect_key($job, array_flip(['fid', 'uuid', 'token'])));
      if ($job['state'] !== 'ready') {
        return $this->statusForm($form, $job);
      }
      $preview = $job['details'] + $form_state->get('job') + ['expires' => $job['expires']];
      $form_state->set('preview', $preview);
    }
    if ($preview) {
      if (isset($preview['token'])) {
        $form['ticket'] = ['#type' => 'hidden', '#default_value' => $preview['token']];
      }
      $form['summary'] = [
        '#theme' => 'item_list',
        '#title' => $this->t('Review @source', ['@source' => $preview['source']]),
        '#items' => array_map(static fn($name) => ['#plain_text' => $name], $preview['names']),
      ];
      $form['kind']['#markup'] = $preview['extension'] === 'zip'
        ? $this->t('Dataset with @count features. Declared coordinate system: @crs. No hosted item will be created.', [
          '@count' => $preview['features'],
          '@crs' => $preview['crs'],
        ])
        : $this->t('The model will be saved as one self-contained glTF file.');
      $form['deadline'] = [
        '#prefix' => '<p>',
        '#markup' => $this->t('Save the draft before @deadline. After that, upload the package again for a new review.', [
          '@deadline' => $this->dates->format($preview['expires'], 'custom', 'Y-m-d H:i:s T'),
        ]),
        '#suffix' => '</p>',
      ];
      $form['name'] = [
        '#type' => 'textfield',
        '#title' => $this->t('Media name'),
        '#description' => $this->t('Name this Media item so reviewers can find the draft. Use at most 255 characters.'),
        '#required' => TRUE,
        '#maxlength' => 255,
      ];
      $form['alternative'] = [
        '#type' => 'textarea',
        '#title' => $this->t('Text alternative'),
        '#description' => $this->t('Describe the important features, source and findings for someone who cannot use the visualization.'),
        '#required' => TRUE,
        '#maxlength' => 2000,
      ];
      $form += $this->attributeTableElements($preview);
    }
    else {
      $form['model_choices'] = $this->models->choices();
      $form['archive'] = [
        '#type' => 'managed_file',
        '#title' => $this->t('Private ZIP package'),
        '#description' => $this->t('Include one glTF model with local resources or one shapefile with matching SHX, DBF and PRJ files. Maximum 32 entries and 32 MiB expanded. Scanner limits may be lower. Larger packages are inspected in the background. Return here to see the result.'),
        '#upload_location' => $this->prepareIntake(),
        '#upload_validators' => [
          'FileExtension' => ['extensions' => 'zip'],
          'FileSizeLimit' => ['fileLimit' => 33554432],
        ],
        '#required' => TRUE,
      ];
      $form['target'] = [
        '#type' => 'entity_autocomplete',
        '#target_type' => 'media',
        '#selection_settings' => ['target_bundles' => ['visualization_package']],
        '#title' => $this->t('Replace existing package'),
        '#description' => $this->t('Leave empty to create new media. Replacement saves a new draft for review.'),
      ];
    }
    $form['actions']['#type'] = 'actions';
    $form['actions']['submit'] = [
      '#type' => 'submit',
      '#value' => $preview ? $this->t('Save draft') : $this->t('Preview package'),
    ];
    if ($preview) {
      $form['actions']['cancel'] = [
        '#type' => 'submit',
        '#value' => $this->t('Cancel'),
        '#limit_validation_errors' => [],
        '#submit' => ['::cancel'],
      ];
    }
    return $form;
  }

  /**
   * Shows author-only status without exposing paths or file IDs.
   */
  private function statusForm(array $form, array $job): array {
    $form['ticket'] = ['#type' => 'hidden', '#default_value' => $job['token']];
    $details = $job['details'];
    $pending = $job['state'] === 'pending';
    $form['status'] = [
      '#prefix' => '<p role="status">',
      '#suffix' => '</p>',
      '#plain_text' => match (TRUE) {
        $pending => $this->t('Your package is awaiting inspection. Return here after the next scheduled check. No draft has been created.'),
        $job['state'] === 'expired' => $this->t('This review expired. Start again with a fresh upload.'),
        isset($details['missing']) => $this->t('Add the missing files or types and try again. Missing components: @names.', ['@names' => implode(', ', $details['missing'])]),
        isset($details['unsupported']) => $this->t('Remove the unsupported file @member and try again.', ['@member' => $details['unsupported']]),
        default => $this->t('Inspection failed. Check the package, private storage and scanner before retrying.'),
      },
    ];
    $form['actions']['#type'] = 'actions';
    if (!$pending) {
      $form['model_choices'] = $this->models->choices();
    }
    if ($pending) {
      $form['actions']['refresh'] = [
        '#type' => 'link',
        '#title' => $this->t('Check status'),
        '#url' => Url::fromRoute('visualizations_package.import'),
      ];
    }
    $form['actions']['cancel'] = [
      '#type' => 'submit',
      '#value' => $pending ? $this->t('Cancel inspection') : $this->t('Return to upload'),
      '#submit' => ['::cancel'],
    ];
    return $form;
  }

  /**
   * Deletes only the current editor's temporary file under its inspection lock.
   */
  public function cancel(array &$form, FormStateInterface $form_state): void {
    $request = $form_state->get('preview') ?? $form_state->get('job');
    $key = 'visualizations_package:file:' . $request['fid'];
    $form_state->setRedirect('visualizations_package.import');
    if (!$this->lock->acquire($key, 600)) {
      $this->messenger()->addError($this->t('Inspection is in progress. Try canceling again shortly.'));
      return;
    }
    try {
      if (isset($request['token']) && (($this->queue->status()['token'] ?? NULL) !== $request['token']
        || ($form_state->getUserInput()['ticket'] ?? NULL) !== $request['token'])) {
        return;
      }
      try {
        $file = $this->queue->archive($request['fid'], $request['uuid'] ?? NULL);
      }
      catch (\RuntimeException) {
        // Expired temporary uploads may already have been removed by cron.
        $file = NULL;
      }
      $file?->delete();
      if (isset($request['token'])) {
        $this->queue->forget($request['token']);
      }
    }
    finally {
      $this->lock->release($key);
    }
  }

  /**
   * Rechecks the latest revision and the editor's transition and field access.
   */
  private function draft(int $id, ?int $revision): MediaInterface {
    $storage = $this->entities->getStorage('media');
    $type = $this->entities->getStorage('media_type')->load('visualization_package');
    if (!$type || $type->getSource()->getPluginId() !== 'file') {
      throw new \RuntimeException();
    }
    // The editor can lose access during a scan. Recheck the stored account.
    $account = $this->entities->getStorage('user')->loadUnchanged($this->currentUser()->id());
    if (!$account || !$account->isAuthenticated() || !$account->isActive()
      || array_diff($this->currentUser()->getRoles(), $account->getRoles())
      || !$account->hasPermission('import visualization packages')) {
      throw new \RuntimeException();
    }
    $this->entities->getAccessControlHandler('media')->resetCache();
    if ($id) {
      // A scan may take several seconds. Drop the request's cached revision.
      $storage->resetCache([$id]);
      $latest = $storage->getLatestRevisionId($id);
      $media = $latest ? $storage->loadRevision($latest) : NULL;
      if (!$media instanceof MediaInterface || ($revision !== NULL && $revision !== (int) $latest)
        || $media->bundle() !== $type->id() || !$media->access('view', $account)
        || (!$media->isDefaultRevision() && !$media->access('view revision', $account))
        || !$media->access('update', $account) || count($media->getTranslationLanguages()) !== 1) {
        throw new \RuntimeException();
      }
    }
    else {
      if (!$this->entities->getAccessControlHandler('media')->createAccess($type->id(), $account)) {
        throw new \RuntimeException();
      }
      $media = $storage->create(['bundle' => $type->id(), 'uid' => $account->id()]);
    }
    $field = $type->getSource()->getSourceFieldDefinition($type);
    if (!$field || $field->getSetting('uri_scheme') !== 'private' || !$field->getSetting('description_field')
      || !$media->get($field->getName())->access('edit', $account) || !$media->get('name')->access('edit', $account)
      || !$this->moderation->isModeratedEntity($media)) {
      throw new \RuntimeException();
    }
    foreach ($this->transitions->getValidTransitions($media, $account) as $transition) {
      $state = $transition->to();
      if ($state instanceof ContentModerationState && $state->id() === 'draft' && !$state->isPublishedState() && !$state->isDefaultRevisionState()) {
        return $media;
      }
    }
    throw new \RuntimeException();
  }

  /**
   * {@inheritdoc}
   */
  public function validateForm(array &$form, FormStateInterface $form_state): void {
    parent::validateForm($form, $form_state);
    if (!$form_state->get('preview')) {
      return;
    }
    if (trim((string) $form_state->getValue('name')) === '') {
      $form_state->setErrorByName('name', $this->t('The Media name field is required.'));
    }
    if (trim((string) $form_state->getValue('alternative')) === '') {
      $form_state->setErrorByName('alternative', $this->t('The Text alternative field is required. Describe the important features, source and findings.'));
    }
    $columns = $this->selectedAttributeColumns($form_state);
    if ($columns === []) {
      return;
    }
    if (!trim((string) $form_state->getValue('attribute_caption'))) {
      $form_state->setErrorByName('attribute_caption', $this->t('Enter a table caption.'));
    }
    if (!trim((string) $form_state->getValue('attribute_summary'))) {
      $form_state->setErrorByName('attribute_summary', $this->t('Enter a table summary for screen readers.'));
    }
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state): void {
    $preview = $form_state->get('preview');
    $fid = (int) ($preview['fid'] ?? $form_state->getValue('archive')[0] ?? 0);
    $id = (int) ($preview['id'] ?? $form_state->getValue('target'));
    $key = 'visualizations_package:file:' . $fid;
    $target = 'visualizations_package:media:' . $id;
    if (!$this->lock->acquire($key, 600)) {
      $this->messenger()->addError($this->t('This import is already being processed.'));
      $form_state->setRebuild();
      return;
    }
    $locked = FALSE;
    try {
      if ($id) {
        $locked = $this->lock->acquire($target, 600);
        if (!$locked) {
          throw new \RuntimeException();
        }
      }
      $job = $this->queue->status();
      if (isset($preview['token'])) {
        if (($job['token'] ?? NULL) !== $preview['token'] || $job['state'] !== 'ready'
          || ($form_state->getUserInput()['ticket'] ?? NULL) !== $preview['token']
          || $job['fid'] !== $fid || $job['details']['digest'] !== $preview['digest']) {
          $this->messenger()->addError($this->t('This review is no longer available.'));
          $form_state->setRedirect('visualizations_package.import');
          return;
        }
      }
      elseif ($job && (!$preview || $job['fid'] === $fid)) {
        $form_state->setRedirect('visualizations_package.import');
        return;
      }
      $file = $this->queue->archive($fid, $preview['uuid'] ?? NULL);
      $media = $this->draft($id, $preview['revision'] ?? NULL);
      if ($preview && $preview['expires'] <= $this->clock->getCurrentTime()) {
        throw new \RuntimeException();
      }
      if (!$preview && $this->queue->background($file)) {
        $this->queue->enqueue($file, $id, (int) $media->getRevisionId());
        $this->messenger()->addStatus($this->t('Queued for inspection. Return here to review the result before saving a draft.'));
        $form_state->setRedirect('visualizations_package.import');
        return;
      }
      $attributeTable = NULL;
      $result = $this->inspector->inspect($file, function (array $entries, string $digest) use ($form_state, &$attributeTable): array {
        $result = $this->review->inspect($entries, $digest);
        $columns = $this->currentUser()->hasPermission('draft visualization attribute tables')
          ? $this->selectedAttributeColumns($form_state)
          : [];
        $dbf = $columns === [] ? NULL : $this->review->dbf($entries);
        if ($dbf !== NULL) {
          $attributeTable = $this->dbfReader->read($dbf['path'], $columns, $dbf['encoding']);
        }
        return $result;
      }, $preview['digest'] ?? NULL);
      if (!$preview) {
        // Keep bytes and temporary paths out of the cached form state.
        unset($result['data']);
        $form_state->set('preview', $result + [
          'source' => $file->getFilename(),
          'uuid' => $file->uuid(),
          'fid' => $fid,
          'id' => $id,
          'revision' => (int) $media->getRevisionId(),
          'expires' => $this->clock->getCurrentTime() + 900,
        ])->setRebuild();
        return;
      }
      if (!trim($form_state->getValue('name')) || !trim($form_state->getValue('alternative'))) {
        throw new \RuntimeException();
      }
      $this->saveDraft($file, $result, $form_state);
      if ($attributeTable !== NULL) {
        $this->tableDrafts->saveDraft(
          $attributeTable,
          (string) $form_state->getValue('attribute_caption'),
          (string) $form_state->getValue('attribute_summary'),
          $this->currentUser(),
        );
      }
      if (isset($preview['token'])) {
        $this->queue->forget($preview['token']);
      }
      $this->messenger()->addStatus($this->t('Saved a private draft for review.'));
      $form_state->setRedirect('visualizations_package.import');
    }
    catch (\Exception $error) {
      if (isset($file) && $file->isTemporary()) {
        $file->delete();
        if (isset($preview['token'])) {
          $this->queue->forget($preview['token']);
        }
      }
      if ($preview && $preview['expires'] <= $this->clock->getCurrentTime()) {
        $this->messenger()->addError($this->t('This review expired. Start again with a fresh upload.'));
      }
      elseif ($error instanceof UnsupportedMemberException) {
        $this->messenger()->addError($this->t('Remove the unsupported file @member and upload the package again.', ['@member' => $error->member]));
      }
      elseif ($error instanceof MissingComponentsException) {
        $this->messenger()->addError($this->t('Add the missing components and try again. Missing files or types: @names.', ['@names' => implode(', ', $error->names)]));
      }
      elseif ($error instanceof MalformedDbfException || $error instanceof DbfLimitException) {
        $this->messenger()->addError($this->t('The scanned attribute table could not be turned into a data table. Choose supported fields within the configured limits. The package was not saved.'));
      }
      else {
        $this->messenger()->addError($this->t('Import stopped. Include one glTF and all referenced files, or one matching SHP, SHX, DBF and PRJ set. Remove extra files. Check private storage, scanner and draft permissions before retrying.'));
      }
      $form_state->set('preview', NULL)->setRebuild();
    }
    finally {
      if ($locked) {
        $this->lock->release($target);
      }
      $this->lock->release($key);
    }
  }

  /**
   * Creates the private intake directory used by the managed file widget.
   *
   * FileSystem::prepareDirectory() stats a missing stream URI without
   * suppression, which logs a PHP warning through the file_system decorator.
   * mkdir() on the resolved local path avoids that first-upload warning.
   * INTAKE keeps a trailing slash for prefix checks; the upload location does
   * not.
   */
  private function prepareIntake(): string {
    $directory = rtrim(InspectionQueue::INTAKE, '/');
    $target = StreamWrapperManager::getTarget($directory);
    $private = $this->files->realpath('private://');
    if (is_string($private) && is_string($target) && $target !== '') {
      $local = $private . '/' . $target;
      if (!is_dir($local)) {
        $this->files->mkdir($local, NULL, TRUE);
      }
    }
    $this->files->prepareDirectory($directory, FileSystemInterface::CREATE_DIRECTORY);
    return $directory;
  }

  /**
   * Saves a distinct file for each revision, preserving prior file references.
   */
  private function saveDraft(FileInterface $archive, array $result, FormStateInterface $state): void {
    $preview = $state->get('preview');
    $directory = self::OUTPUT;
    if (!$this->files->prepareDirectory($directory, FileSystemInterface::CREATE_DIRECTORY)) {
      throw new \RuntimeException();
    }
    $data = $result['data'] ?? file_get_contents($archive->getFileUri(), FALSE, NULL, 0, 33554433);
    if (!is_string($data) || (!isset($result['data']) && !hash_equals($preview['digest'], hash('sha256', $data)))) {
      throw new \RuntimeException();
    }
    $destination = $directory . '/' . bin2hex(random_bytes(16)) . '.' . $result['extension'];
    try {
      $output = $this->repository->writeData($data, $destination, FileExists::Error);
      $media = $this->draft($preview['id'], $preview['revision']);
      $field = $media->getSource()->getConfiguration()['source_field'];
      $media->setName(trim($state->getValue('name')));
      $media->set($field, [
        'target_id' => $output->id(),
        'description' => trim($state->getValue('alternative')),
      ]);
      $media->setNewRevision(TRUE);
      $media->setRevisionUserId($this->currentUser()->id());
      $media->setUnpublished();
      $media->set('moderation_state', 'draft');
      if ($media->validate()->count()) {
        throw new \RuntimeException();
      }
      // Bind the managed file to this item before the storage-level check.
      // File deletion also removes this record on a failed save.
      $this->records->get('visualizations_package')->set($output->getFileUri(), [
        'media' => $media->uuid(),
        'file' => $output->uuid(),
        'digest' => hash('sha256', $data),
      ]);
      // Final scans and private storage can outlast the review window.
      if ($preview['expires'] <= $this->clock->getCurrentTime()) {
        throw new \RuntimeException();
      }
      $media->save();
    }
    catch (\Throwable $error) {
      if (isset($output)) {
        $output->delete();
      }
      elseif (!$error instanceof FileExistsException && file_exists($destination)
        && !$this->entities->getStorage('file')->loadByProperties(['uri' => $destination])) {
        // FileRepository may fail to save the entity after writing its bytes.
        $this->files->delete($destination);
      }
      throw $error;
    }
    $archive->delete();
  }

  /**
   * Adds optional field selection when a scanned shapefile has DBF columns.
   *
   * @param array<string, mixed> $preview
   *   Inspected package metadata.
   *
   * @return array<string, mixed>
   *   Form elements, or empty when the author cannot draft a table.
   */
  private function attributeTableElements(array $preview): array {
    $fields = $preview['attribute_fields'] ?? NULL;
    if (!is_array($fields) || $fields === []
      || !$this->currentUser()->hasPermission('draft visualization attribute tables')) {
      return [];
    }
    $options = [];
    foreach ($fields as $field) {
      if (!is_array($field) || !is_string($field['name'] ?? NULL)) {
        continue;
      }
      $options[$field['name']] = $field['name'] . ' (' . ($field['type'] ?? '?') . ')';
    }
    if ($options === []) {
      return [];
    }
    return [
      'attribute_table' => [
        '#type' => 'fieldset',
        '#title' => $this->t('Accessible data table'),
        '#description' => $this->t('Optional. Select fields to save an unpublished HTML table for review. The table is never published automatically.'),
        'attribute_columns' => [
          '#type' => 'checkboxes',
          '#title' => $this->t('Attribute fields to include'),
          '#description' => $this->t('Choose one or more scanned attribute fields. Each selected field becomes a column in the draft table.'),
          '#options' => $options,
        ],
        'attribute_caption' => [
          '#type' => 'textfield',
          '#title' => $this->t('Table caption'),
          '#description' => $this->t('A short visible title announced with the table. Required when you select fields.'),
          '#maxlength' => 255,
        ],
        'attribute_summary' => [
          '#type' => 'textarea',
          '#title' => $this->t('Table summary'),
          '#description' => $this->t('Describe how to read the table for people using a screen reader. Required when you select fields. This is stored with the unpublished draft.'),
          '#maxlength' => 2000,
        ],
      ],
    ];
  }

  /**
   * Returns selected shapefile attribute names.
   *
   * @return list<string>
   *   Field names in form order.
   */
  private function selectedAttributeColumns(FormStateInterface $form_state): array {
    $selected = [];
    foreach ((array) $form_state->getValue('attribute_columns') as $name => $value) {
      if (is_string($name) && $name !== '' && $value !== 0 && $value !== '0' && $value !== NULL && $value !== FALSE) {
        $selected[] = $name;
      }
    }
    return $selected;
  }

}
