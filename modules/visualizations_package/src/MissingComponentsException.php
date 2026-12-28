<?php

declare(strict_types=1);

namespace Drupal\visualizations_package;

/**
 * Carries missing package member names, never server paths.
 */
final class MissingComponentsException extends \RuntimeException {

  /**
   * Constructs a message for incomplete packages.
   */
  public function __construct(public readonly array $names) {
    parent::__construct('The package is incomplete.');
  }

}
