<?php

/**
 * @file
 * Writes a 256-pixel public-domain PNG tile for local map tests.
 */

declare(strict_types=1);

$path = $argv[1] ?? '';
if ($path === '') {
  fwrite(STDERR, "Usage: php make-tile.php <path>\n");
  exit(2);
}

$image = imagecreatetruecolor(256, 256);
if ($image === FALSE) {
  fwrite(STDERR, "GD is required to build map tiles.\n");
  exit(1);
}
$fill = imagecolorallocate($image, 196, 214, 176);
$line = imagecolorallocate($image, 92, 117, 74);
imagefill($image, 0, 0, $fill);
imagerectangle($image, 8, 8, 247, 247, $line);
imagestring($image, 3, 72, 120, 'local tile', $line);
$directory = dirname($path);
if (!is_dir($directory) && !mkdir($directory, 0775, TRUE) && !is_dir($directory)) {
  throw new RuntimeException('Unable to create ' . $directory);
}
imagepng($image, $path);
imagedestroy($image);
