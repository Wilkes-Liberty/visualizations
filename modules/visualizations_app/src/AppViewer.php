<?php

declare(strict_types=1);

namespace Drupal\visualizations_app;

use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Controller\ControllerBase;
use Drupal\Core\Flood\FloodInterface;
use Drupal\Core\Url;
use Drupal\file\FileInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Drupal\media\MediaInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

/**
 * Renders cacheable summaries. Launch URLs never enter rendered page caches.
 */
final class AppViewer extends ControllerBase {

  /**
   * Limits the frequency of snapshot requests.
   */
  public function __construct(private readonly FloodInterface $limiter) {}

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): static {
    return new static($container->get('flood'));
  }

  /**
   * Builds the published placement after checking access.
   */
  public static function build(MediaInterface $media): array {
    $access = AppMedia::access($media, \Drupal::currentUser());
    $config = \Drupal::config('visualizations_app.settings');
    $build = [];
    if ($access->isAllowed()) {
      $build = self::panel((string) $media->label(), (string) $media->get('field_app_summary')->value);
      $account = \Drupal::currentUser();
      if ($config->get('enabled') && Runtime::protectedReads()
        && (!$account->isAuthenticated() || !$account->hasPermission('open protected interactive applications'))) {
        $build['restricted'] = ['#plain_text' => t('A signed-in account with permission is required to open this application.')];
      }
      elseif ($config->get('enabled') && Runtime::configuration()) {
        $build['#attributes']['data-launch'] = Url::fromRoute('visualizations_app.launch', [
          'media' => $media->id(),
        ], ['query' => ['revision' => $media->getRevisionId()]])->toString();
      }
      else {
        $build['unavailable'] = ['#plain_text' => t('The interactive application is currently unavailable.')];
      }
    }
    $metadata = CacheableMetadata::createFromObject($access)->addCacheableDependency($config);
    if (Runtime::protectedReads()) {
      $metadata->addCacheContexts(['user.permissions', 'user.roles:authenticated']);
    }
    $metadata->applyTo($build);
    return $build;
  }

  /**
   * Provides a stable text alternative for both placements and previews.
   */
  public static function panel(string $title, string $summary): array {
    $options = Runtime::configuration();
    return [
      '#type' => 'container',
      '#attributes' => [
        'class' => ['interactive-application'],
        'data-app-title' => $title,
        'data-app-origin' => $options['origin'] ?? '',
        'role' => 'group',
        'aria-label' => $title,
      ],
      '#attached' => ['library' => ['visualizations_app/viewer']],
      'title' => ['#type' => 'container', 'text' => ['#plain_text' => $title]],
      'summary' => ['#type' => 'container', 'text' => ['#plain_text' => $summary]],
    ];
  }

  /**
   * Checks the current revision again when a visitor opens the application.
   */
  public function open(MediaInterface $media, Request $request): JsonResponse {
    if (!$this->config('visualizations_app.settings')->get('enabled')
      || (Runtime::protectedReads() && (!$this->currentUser()->isAuthenticated() || !$this->currentUser()->hasPermission('open protected interactive applications')))
      || $request->headers->get('Origin') !== $request->getSchemeAndHttpHost()
      || $request->headers->get('X-Requested-With') !== 'XMLHttpRequest'
      || (string) $media->getRevisionId() !== $request->query->get('revision')
      || !AppMedia::access($media, $this->currentUser())->isAllowed()
      || !$this->limiter->isAllowed('visualizations_app.launch', 60, 60)) {
      throw new AccessDeniedHttpException();
    }
    $this->limiter->register('visualizations_app.launch', 60);
    try {
      $file = $media->get('field_app_zip')->entity;
      if (!$file instanceof FileInterface) {
        throw new \RuntimeException('Package missing.');
      }
      if (!AppGate::allows($file)) {
        return new JsonResponse(['unavailable' => TRUE], 403, ['Cache-Control' => 'private, no-store']);
      }
      $path = Review::path($file);
      $digest = (string) $media->get('field_app_digest')->value;
      if (!hash_equals($digest, hash_file('sha256', $path) ?: '')) {
        throw new \RuntimeException('Package changed.');
      }
      $url = Runtime::publish($path, $digest, (string) $media->get('field_app_entry')->value, (string) $media->get('field_app_script')->value, (string) $media->get('field_app_mount')->value, (int) $media->id());
    }
    catch (\Exception) {
      return new JsonResponse(['unavailable' => TRUE], 503, ['Cache-Control' => 'private, no-store']);
    }
    return new JsonResponse($url, 200, ['Cache-Control' => 'private, no-store']);
  }

}
