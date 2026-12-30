<?php

declare(strict_types=1);

namespace Drupal\visualizations_app;

use Drupal\Core\Entity\EntityFormInterface;
use Drupal\Core\Form\FormStateInterface;
use Drupal\file\Entity\File;
use Drupal\file\FileInterface;
use Drupal\media\MediaInterface;
use Drupal\visualizations_app\Package\AppArchive;

/**
 * Binds a publisher's preview to the exact bytes and launch options saved.
 */
final class Review {

  /**
   * Tracks approval on this exact Media object for the duration of the save.
   */
  private static ?\WeakMap $approvals = NULL;

  /**
   * Records a trusted publisher's decision before a programmatic save.
   *
   * Call only after reviewing the selected bytes, dependencies and options.
   * Entity storage independently inspects the archive and checks permissions.
   */
  public static function approve(MediaInterface $media): void {
    if (!\Drupal::currentUser()->hasPermission('review interactive applications')) {
      throw new \LogicException('A trusted publisher must approve the application.');
    }
    self::$approvals ??= new \WeakMap();
    self::$approvals[$media] = self::selection($media);
  }

  /**
   * Consumes the approval so a later edit requires a separate decision.
   */
  public static function consume(MediaInterface $media): bool {
    $expected = self::$approvals[$media] ?? NULL;
    if (!$expected) {
      return FALSE;
    }
    unset(self::$approvals[$media]);
    return $expected === self::selection($media);
  }

  /**
   * Captures every value that controls executable content.
   */
  private static function selection(MediaInterface $media): array {
    $selection = [\Drupal::currentUser()->id()];
    foreach (['zip', 'digest', 'entry', 'script', 'mount'] as $key) {
      $selection[] = $media->get('field_app_' . $key)->getValue();
    }
    return $selection;
  }

  /**
   * Allows a folder prefix without relative segments or URL components.
   */
  public static function validMount(string $mount): bool {
    return $mount === '' || (strlen($mount) <= 512
      && preg_match('#^/(?:[a-zA-Z0-9_.-]+/)*[a-zA-Z0-9_.-]*$#D', $mount)
      && !preg_match('#(?:^|/)\.{1,2}(/|$)#', $mount));
  }

  /**
   * Accepts only local private uploads outside the web root.
   */
  public static function path(FileInterface $file): string {
    $uri = (string) $file->getFileUri();
    $fs = \Drupal::service('file_system');
    $path = $fs->realpath($uri);
    $directory = $fs->realpath('private://interactive-applications');
    if (!$path || !$directory || !is_file($path) || is_link($uri)
      || !str_starts_with($uri, 'private://interactive-applications/')
      || dirname($path) !== $directory || str_starts_with($path, \Drupal::root() . '/')
      || strtolower(pathinfo($path, PATHINFO_EXTENSION)) !== 'zip') {
      throw new \InvalidArgumentException('Use a ZIP in local private application storage.');
    }
    return $path;
  }

  /**
   * Scans the original and every nonempty member through the same site policy.
   */
  public static function inspect(FileInterface $file): array {
    $path = self::path($file);
    $policy = \Drupal::service('upload_guard.policy');
    $candidate = clone $file;
    $candidate->setFileUri($path);
    $result = $policy->examine($candidate);
    if ($result['verdict'] !== 'clean') {
      throw new \InvalidArgumentException('The scanner could not clear this package.');
    }
    $report = AppArchive::inspect($path, static function (string $temp, string $name) use ($policy, $file): bool {
      $member = clone $file;
      $member->setFileUri($temp);
      $member->setFilename(basename($name));
      return $policy->examine($member)['verdict'] === 'clean';
    });
    if ($report['digest'] !== $result['digest']) {
      throw new \InvalidArgumentException('The package changed. Review it again.');
    }
    $report['fid'] = (int) $file->id();
    return $report;
  }

  /**
   * Adds a review step to the core Media form.
   */
  public static function alter(array &$form, FormStateInterface $state, MediaInterface $media): void {
    if (!\Drupal::currentUser()->hasPermission('review interactive applications')) {
      $form['#access'] = FALSE;
      return;
    }
    $form['#cache']['max-age'] = 0;
    $form['#validate'][] = [self::class, 'validate'];
    $form['#entity_builders'][] = [self::class, 'populate'];
    $button = [
      '#type' => 'submit',
      '#submit' => [[self::class, 'inspectSubmission']],
      '#limit_validation_errors' => [['field_app_zip'], ['app_entry'], ['app_script'], ['app_mount']],
    ];
    $form['app_review'] = [
      '#value' => t('Review package'),
      '#name' => 'app_review',
      '#weight' => 10,
    ] + $button;
    $form['app_help'] = [
      '#weight' => 11,
      '#plain_text' => t('Review the ZIP before saving. Keep its original files, choose the start page and preview the navigation. Only approve code from a source you trust. People who open the application can read every file in the ZIP, even files the start page never links to. Check for private information and distribution rights before you preview or publish.'),
    ];
    if (!$media->isNew() && $media->isPublished()) {
      $form['app_withdraw'] = [
        '#weight' => 9,
        '#plain_text' => t('To withdraw the current application, clear Published and save without replacing the ZIP. You do not need to run the application again.'),
      ];
    }
    $report = $state->get('app_report');
    if (!$report) {
      return;
    }
    $items = [];
    foreach ($report['warnings'] as $warning) {
      $items[] = ['#plain_text' => $warning];
    }
    foreach ($report['external'] as $host) {
      $items[] = ['#plain_text' => t('The package mentions @host. Requests for external resources are blocked.', ['@host' => $host])];
    }
    $form['app_findings'] = [
      '#weight' => 12,
      '#type' => 'details',
      '#open' => TRUE,
      '#title' => t('@files files and @folders folders reviewed', [
        '@files' => count($report['entries']),
        '@folders' => $report['directories'],
      ]),
      'warnings' => ['#theme' => 'item_list', '#items' => $items],
      'hint' => ['#plain_text' => t('These suggestions come from a file review. Test navigation, keyboard access and downloads. A scan cannot establish what the application does.')],
      'inventory' => [
        '#type' => 'details',
        '#title' => t('Files in the original archive'),
        'list' => [
          '#theme' => 'item_list',
          '#items' => array_map(static fn($path) => ['#plain_text' => $path], $report['entries']),
        ],
      ],
    ];
    $same = (int) $media->get('field_app_zip')->target_id === $report['fid'];
    $form['app_entry'] = [
      '#type' => 'select',
      '#title' => t('Start page'),
      '#options' => array_combine($report['pages'], $report['pages']),
      '#empty_option' => t('Choose an HTML page'),
      '#default_value' => ($same ? $media->get('field_app_entry')->value : '') ?: $report['start'],
      '#weight' => 13,
    ];
    $scripts = array_filter($report['entries'], static fn($path) => preg_match('/\.js$/iD', $path));
    $form['app_script'] = [
      '#type' => 'select',
      '#title' => t('Optional startup script'),
      '#description' => t('Leave this empty when the page already loads its scripts. For an HTML fragment, choose the script that starts the application. The original stays unchanged.'),
      '#options' => ['' => t('Use the page as supplied')] + array_combine($scripts, $scripts),
      '#default_value' => ($same ? $media->get('field_app_script')->value : NULL) ?? $report['script'],
      '#weight' => 14,
    ];
    $form['app_mount'] = [
      '#type' => 'textfield',
      '#title' => t('Original asset path'),
      '#description' => t('Leave blank for relative links. If the application expects a fixed folder such as /exhibits/tour/, enter that path to look up files inside the ZIP.'),
      '#default_value' => $same ? $media->get('field_app_mount')->value : '',
      '#maxlength' => 512,
      '#weight' => 15,
    ];
    if (!empty($report['mount'])) {
      $form['app_mount']['#attributes']['data-suggested-path'] = $report['mount'];
      $form['app_mount']['#description'] = t('The application mentions @path. Use this path if the preview cannot find its local files. Leave it blank for relative links.', ['@path' => $report['mount']]);
      $form['#attached']['library'][] = 'visualizations_app/viewer';
    }
    $form['app_preview'] = [
      '#name' => 'app_preview',
      '#value' => t('Preview application'),
      '#weight' => 16,
    ] + $button;
    if ($url = $state->get('app_preview_url')) {
      $panel = AppViewer::panel((string) t('Application preview'), (string) t('This preview runs on an isolated host. Test the controls here. The host blocks external data requests. Changes inside the preview stay in this browser session.'));
      $panel['#attributes']['data-preview'] = $url['url'];
      if (isset($url['proof'])) {
        $panel['#attributes']['data-proof'] = $url['proof'];
      }
      $panel['#weight'] = 17;
      $form['app_panel'] = $panel;
      $form['app_approved'] = [
        '#type' => 'checkbox',
        '#title' => t('I reviewed this version and trust it to run as an interactive application.'),
        '#weight' => 18,
      ];
    }
  }

  /**
   * Reads the file from the processed widget, never from a supplied path.
   */
  private static function selected(FormStateInterface $state): FileInterface {
    $fid = $state->getValue(['field_app_zip', 0, 'fids', 0]) ?? $state->getValue(['field_app_zip', 0, 'target_id']);
    $file = $fid ? File::load($fid) : NULL;
    if (!$file || !$file->access('view') || ($file->isTemporary() && (int) $file->getOwnerId() !== (int) \Drupal::currentUser()->id())) {
      throw new \InvalidArgumentException('Choose an application ZIP that you can view.');
    }
    return $file;
  }

  /**
   * Ensures all runtime choices belong to the reviewed file.
   */
  private static function choices(FormStateInterface $state): array {
    $report = $state->get('app_report');
    $file = self::selected($state);
    $entry = (string) $state->getValue('app_entry');
    $script = (string) $state->getValue('app_script');
    $mount = trim((string) $state->getValue('app_mount'));
    if (!$report || !self::validMount($mount) || (int) $file->id() !== $report['fid'] || $report['digest'] !== hash_file('sha256', self::path($file))
      || !in_array($entry, $report['pages'], TRUE) || strlen($entry) > 512
      || ($script !== '' && (!preg_match('/\.js$/iD', $script) || !in_array($script, $report['entries'], TRUE) || strlen($script) > 512))) {
      throw new \InvalidArgumentException('Review the ZIP again and select a valid start page and asset path.');
    }
    return ['entry' => $entry, 'script' => $script, 'mount' => $mount, 'digest' => $report['digest']];
  }

  /**
   * Reviews the upload or opens a short-lived isolated preview.
   */
  public static function inspectSubmission(array &$form, FormStateInterface $state): void {
    $state->setRebuild();
    $input = $state->getUserInput();
    unset($input['app_approved']);
    $state->setUserInput($input);
    $state->set('app_preview_url', NULL)->set('app_previewed', NULL);
    try {
      $file = self::selected($state);
      if ($state->getTriggeringElement()['#name'] === 'app_review') {
        $state->set('app_report', NULL);
        $state->set('app_report', self::inspect($file));
        return;
      }
      $choices = self::choices($state);
      if (!AppGate::allows($file)) {
        throw new \InvalidArgumentException('Check the file access policy and your approved roles before previewing this package.');
      }
      $url = Runtime::publish(self::path($file), $choices['digest'], $choices['entry'], $choices['script'], $choices['mount'], 0, (int) $file->id());
      $state->set('app_preview_url', $url)->set('app_previewed', $choices);
    }
    catch (\InvalidArgumentException $error) {
      \Drupal::messenger()->addError(t('Package review stopped. @message', ['@message' => $error->getMessage()]));
    }
    catch (\RuntimeException) {
      \Drupal::messenger()->addError(t('Preview is unavailable. Ask an administrator to check the isolated host and private storage.'));
    }
  }

  /**
   * Prevents a changed or unreviewed package from being saved.
   */
  public static function validate(array &$form, FormStateInterface $state): void {
    if (!empty($state->getTriggeringElement()['#limit_validation_errors'])) {
      return;
    }
    try {
      $form_object = $state->getFormObject();
      $media = $form_object instanceof EntityFormInterface ? $form_object->getEntity() : NULL;
      if ($media instanceof MediaInterface && !$media->isNew()
        && $state->hasValue(['status', 'value']) && !$state->getValue(['status', 'value'])
        && (int) $media->get('field_app_zip')->target_id === (int) self::selected($state)->id()) {
        $state->set('app_previewed', NULL);
        return;
      }
      if ($state->getValue('app_approved') && self::choices($state) === $state->get('app_previewed')) {
        return;
      }
    }
    catch (\InvalidArgumentException) {
      // The error below offers the same recovery for a replaced file.
    }
    $state->setErrorByName('field_app_zip', t('Review the current ZIP, preview your choices and confirm you trust this version before saving.'));
  }

  /**
   * Stores the reviewed launch options on the revision.
   */
  public static function populate(string $type, MediaInterface $media, array &$form, FormStateInterface $state): void {
    if ($choices = $state->get('app_previewed')) {
      foreach ($choices as $key => $value) {
        $media->set('field_app_' . $key, $value);
      }
      if ($state->getValue('app_approved') && $state->isValidationComplete() && !$state->hasAnyErrors()) {
        self::approve($media);
      }
    }
  }

}
