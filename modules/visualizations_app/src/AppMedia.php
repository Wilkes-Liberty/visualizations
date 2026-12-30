<?php

declare(strict_types=1);

namespace Drupal\visualizations_app;

use Drupal\Core\Access\AccessResult;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Render\Element;
use Drupal\Core\Session\AccountInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\Core\Url;
use Drupal\file\FileInterface;
use Drupal\media\Entity\Media;
use Drupal\media\MediaInterface;
use Drupal\media_library\MediaLibraryState;

/**
 * Checks a published application before revealing its name or content.
 */
final class AppMedia {

  public const PACKAGE_FIELDS = [
    'field_app_zip',
    'field_app_summary',
    'field_app_entry',
    'field_app_script',
    'field_app_mount',
    'field_app_digest',
  ];

  /**
   * Leaves the library open for selection. Review occurs in the full form.
   */
  public static function restrictLibrary(array &$form, FormStateInterface $form_state): void {
    $state = $form_state->get('media_library_state');
    if (!$state instanceof MediaLibraryState || $state->getSelectedTypeId() !== 'visualizations_app') {
      return;
    }
    foreach (Element::children($form) as $child) {
      if (!in_array($child, ['status_messages', 'current_selection'], TRUE)) {
        unset($form[$child]);
      }
    }
    $form['#submit'] = [];
    $form['#validate'] = [];
    $form['notice'] = [
      '#plain_text' => new TranslatableMarkup('Choose an existing application. New applications require a package review before you can use them.'),
    ];
    $url = Url::fromRoute('entity.media.add_form', ['media_type' => 'visualizations_app']);
    $form['add'] = [
      '#type' => 'link',
      '#title' => new TranslatableMarkup('Create an interactive application in a new tab'),
      '#url' => $url,
      '#attributes' => ['target' => '_blank', 'rel' => 'noopener'],
      '#access' => \Drupal::currentUser()->hasPermission('review interactive applications') && $url->access(),
      '#prefix' => '<p>',
      '#suffix' => '</p>',
    ];
  }

  /**
   * Includes dependencies on all fields consumed by the viewer.
   */
  public static function access(?MediaInterface $media, AccountInterface $account): AccessResult {
    if (!$media) {
      return AccessResult::forbidden()->addCacheTags(['media_list']);
    }
    $access = AccessResult::allowed()
      ->addCacheableDependency($media)
      ->addCacheTags(['config:media.type.visualizations_app'])
      ->addCacheContexts(['languages:language_content']);
    if ($media->bundle() !== 'visualizations_app' || !$media->isPublished()
      || !$media->isDefaultRevision() || $media->isNew()
      || $media->getRevisionId() !== Media::load($media->id())?->getRevisionId()
      || $media->getSource()->getPluginId() !== 'file'
      || ($media->getSource()->getConfiguration()['source_field'] ?? '') !== 'field_app_zip') {
      return AccessResult::forbidden()->addCacheableDependency($access);
    }
    $access = $access->andIf($media->access('view', $account, TRUE));
    foreach (['name', ...self::PACKAGE_FIELDS] as $name) {
      if (!$access->isAllowed() || !$media->hasField($name)) {
        return AccessResult::forbidden()->addCacheableDependency($access);
      }
      $field = $media->get($name);
      $access = $access->andIf($field->access('view', $account, TRUE))
        ->addCacheableDependency($field->getFieldDefinition());
    }
    $zip = $media->get('field_app_zip');
    if (!$access->isAllowed() || count($zip) !== 1 || $zip->getFieldDefinition()->getSetting('uri_scheme') !== 'private'
      || trim((string) $media->label()) === '' || trim((string) $media->get('field_app_summary')->value) === ''
      || $media->get('field_app_entry')->isEmpty() || $media->get('field_app_digest')->isEmpty()) {
      return AccessResult::forbidden()->addCacheableDependency($access);
    }
    $file = $zip->first()->get('entity')->getValue();
    if (!$file instanceof FileInterface) {
      return AccessResult::forbidden()->addCacheTags(['file_list'])->addCacheableDependency($access);
    }
    // A viewer may use reviewed assets without downloading the source ZIP.
    $access = $access->andIf($file->access('view', $account, TRUE))
      ->andIf($file->get('uri')->access('view', $account, TRUE))
      ->addCacheableDependency($file);
    if (!$access->isAllowed() || !$file->isPermanent()
      || !str_starts_with((string) $file->getFileUri(), 'private://interactive-applications/')
      || strtolower(pathinfo((string) $file->getFileUri(), PATHINFO_EXTENSION)) !== 'zip') {
      return AccessResult::forbidden()->addCacheableDependency($access);
    }
    return $access;
  }

}
