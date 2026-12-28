<?php

declare(strict_types=1);

namespace Drupal\visualizations;

/**
 * Thrown when a DBF exceeds the configured row, column or size bound.
 */
final class DbfLimitException extends \RuntimeException {
}
