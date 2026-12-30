<?php

declare(strict_types=1);

namespace Drupal\visualizations_providers;

/**
 * Enforces the same public data policy for administration and config imports.
 */
final class PublicItem {

  /**
   * Local SDK files relative to the web root, without the extension.
   */
  public const MAPS = [
    'leaflet' => 'libraries/leaflet/dist/leaflet',
    'maplibre' => 'libraries/maplibre-gl/dist/maplibre-gl',
  ];

  /**
   * Permits only stable IDs for approved, well-formed public items.
   */
  public static function approved(mixed $id, mixed $item): bool {
    return self::validId($id) && is_array($item) && ($item['approved'] ?? NULL) === TRUE
      && self::invalidField($item) === NULL;
  }

  /**
   * Keeps machine names safe for configuration keys and catalog references.
   */
  public static function validId(mixed $id): bool {
    return is_string($id) && preg_match('/^[a-z][a-z0-9_]{0,63}$/D', $id);
  }

  /**
   * Returns the first invalid field, including on withdrawn items.
   */
  public static function invalidField(array $item): ?string {
    foreach (['title', 'attribution'] as $field) {
      if (!self::plain($item[$field] ?? NULL)) {
        return $field;
      }
    }
    if (!is_string($item['kind'] ?? NULL)) {
      return 'kind';
    }
    $source = $item['source'] ?? NULL;
    switch ($item['kind']) {
      case 'chart':
        if (!self::plain($item['unit'] ?? NULL)) {
          return 'unit';
        }
        return self::observations($item['rows'] ?? NULL) ? NULL : 'observations';

      case 'tableau':
        return is_string($source) && preg_match('~^https://public\.tableau\.com/views/[A-Za-z0-9_-]{1,200}/[A-Za-z0-9_-]{1,200}$~D', $source) ? NULL : 'source';

      case 'powerbi':
        return is_string($source) && preg_match('~^https://app\.powerbi\.com/view\?r=[a-zA-Z0-9_-]{16,1024}={0,2}$~D', $source) ? NULL : 'source';

      case 'leaflet':
      case 'maplibre':
        if (array_key_exists('source_url', $item)) {
          $url = $item['source_url'];
          if (!is_string($url) || strlen($url) > 255 || !filter_var($url, FILTER_VALIDATE_URL)
            || !str_starts_with($url, 'https://')
            || array_diff_key(parse_url($url), array_flip(['scheme', 'host', 'path']))) {
            return 'source_url';
          }
        }
        if (!is_string($item['tiles'] ?? NULL) || !preg_match('~^/tiles(?:/[A-Za-z0-9_-]{1,64}){1,4}$~D', $item['tiles'])) {
          return 'tiles';
        }
        foreach (['latitude' => 85, 'longitude' => 180] as $field => $limit) {
          if (!self::coordinate($item[$field] ?? NULL, $limit)) {
            return $field;
          }
        }
        return is_int($item['zoom'] ?? NULL) && $item['zoom'] >= 0 && $item['zoom'] <= 18 ? NULL : 'zoom';

      default:
        return 'kind';
    }
  }

  /**
   * Limits public labels to a single line of plain text.
   */
  private static function plain(mixed $value): bool {
    return is_string($value) && trim($value) !== '' && mb_strlen($value) <= 255
      && !preg_match('/[<>\x00-\x1f]/', $value);
  }

  /**
   * Keeps positions within the supported Web Mercator viewport.
   */
  private static function coordinate(mixed $number, int $limit): bool {
    return is_string($number) && preg_match('/^-?\d{1,3}(?:\.\d{1,8})?$/D', $number)
      && abs((float) $number) <= $limit;
  }

  /**
   * Accepts a bounded, nonnegative series with distinct category labels.
   */
  private static function observations(mixed $rows): bool {
    if (!is_array($rows) || !$rows || count($rows) > 50) {
      return FALSE;
    }
    $seen = [];
    foreach ($rows as $row) {
      if (!is_array($row) || !self::plain($row['label'] ?? NULL)
        || str_contains($row['label'], '|') || isset($seen[$row['label']]) || !is_string($row['value'] ?? NULL)
        || !preg_match('/^\d{1,12}(?:\.\d{1,8})?$/D', $row['value'])) {
        return FALSE;
      }
      $seen[$row['label']] = TRUE;
    }
    return TRUE;
  }

}
