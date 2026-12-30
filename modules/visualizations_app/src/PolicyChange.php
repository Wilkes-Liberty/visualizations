<?php

declare(strict_types=1);

namespace Drupal\visualizations_app;

use Drupal\Core\Config\ConfigCrudEvent;
use Drupal\Core\Config\ConfigEvents;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Ends open sessions when an administrator changes the launch policy.
 */
final class PolicyChange implements EventSubscriberInterface {

  /**
   * {@inheritdoc}
   */
  public static function getSubscribedEvents(): array {
    return [ConfigEvents::SAVE => 'changed', ConfigEvents::DELETE => 'changed'];
  }

  /**
   * Applies access changes to earlier launches, including public ones.
   */
  public function changed(ConfigCrudEvent $event): void {
    if ($event->getConfig()->getName() === 'visualizations_app.settings'
      && ($event->isChanged('enabled') || $event->isChanged('protected') || $event->isChanged('gate_roles'))) {
      Runtime::expire(-1);
    }
  }

}
