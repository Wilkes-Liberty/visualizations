<?php

declare(strict_types=1);

namespace Drupal\visualizations_package\Hook;

use Drupal\Core\Entity\EntityFormInterface;
use Drupal\Core\Entity\EntityStorageException;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\KeyValueStore\KeyValueFactoryInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\file\FileInterface;
use Drupal\media\MediaInterface;
use Drupal\visualizations_package\InspectionQueue;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * Binds each private package to its screened bytes and owning Media item.
 */
final class PackageHooks {

  use StringTranslationTrait;

  /**
   * Constructs the package entity and file hooks.
   */
  public function __construct(
    private readonly KeyValueFactoryInterface $keyValue,
    private readonly RequestStack $requestStack,
    private readonly InspectionQueue $queue,
  ) {}

  /**
   * Implements hook_file_download().
   */
  #[Hook('file_download')]
  public function fileDownload($uri) {
    if (str_starts_with($uri, 'private://visualization-intake/')) {
      return -1;
    }
    if (str_starts_with($uri, 'private://visualization-packages/')) {
      $record = $this->keyValue->get('visualizations_package')->get($uri);
      if (!$record) {
        return -1;
      }
      // Core still decides access. The private delivery service verifies the
      // digest against its own scanned snapshot before sending any bytes.
      $request = $this->requestStack->getCurrentRequest();
      if ($request) {
        $request->attributes->set('_upload_guard_expected_sha256', $record['digest']);
      }
    }
  }

  /**
   * Implements hook_media_presave().
   */
  #[Hook('media_presave')]
  public function mediaPresave(MediaInterface $media): void {
    if ($media->bundle() !== 'visualization_package') {
      return;
    }
    // Entity storage also covers API writes and callers that skip validation.
    $field = $media->getSource()->getConfiguration()['source_field'];
    foreach ($media->getTranslationLanguages() as $language) {
      $items = $media->getTranslation($language->getId())->get($field);
      $file = $items->entity;
      $uri = $file instanceof FileInterface ? $file->getFileUri() : NULL;
      $record = $uri ? $this->keyValue->get('visualizations_package')->get($uri) : NULL;
      if (!$record || $record['media'] !== $media->uuid() || $record['file'] !== $file->uuid()
        || count($items) !== 1 || trim((string) ($items->getValue()[0]['description'] ?? '')) === '') {
        throw new EntityStorageException('Import a verified visualization package with a text alternative.');
      }
    }
  }

  /**
   * Implements hook_form_BASE_FORM_ID_alter() for Media.
   */
  #[Hook('form_media_form_alter')]
  public function formMediaFormAlter(array &$form, FormStateInterface $form_state): void {
    $object = $form_state->getFormObject();
    $media = $object instanceof EntityFormInterface ? $object->getEntity() : NULL;
    if ($media instanceof MediaInterface && $media->bundle() === 'visualization_package') {
      $field = $media->getSource()->getConfiguration()['source_field'];
      $form[$field]['#access'] = FALSE;
      $form['package_help'] = [
        '#markup' => $this->t('Use Import a visualization package to add or replace the private source and text alternative.'),
      ];
      if ($media->isNew()) {
        $form['actions']['submit']['#access'] = FALSE;
      }
    }
  }

  /**
   * Implements hook_file_delete().
   */
  #[Hook('file_delete')]
  public function fileDelete(FileInterface $file): void {
    $uri = $file->getFileUri();
    if (str_starts_with($uri, 'private://visualization-packages/')) {
      $this->keyValue->get('visualizations_package')->delete($uri);
    }
  }

  /**
   * Implements hook_cron().
   */
  #[Hook('cron')]
  public function cron(): void {
    $this->queue->run();
  }

}
