<?php

/**
 * @file
 * Writes pass, fail and skip counts from a PHPUnit JUnit log.
 */

declare(strict_types=1);

$junit = $argv[1] ?? '';
$log = $argv[2] ?? '';
$out = $argv[3] ?? '';
if ($junit === '' || $out === '') {
  fwrite(STDERR, "Usage: php summarize-phpunit.php <junit.xml> <log.txt> <summary.json>\n");
  exit(2);
}

$tests = 0;
$assertions = 0;
$failures = 0;
$errors = 0;
$skipped = 0;
if (is_file($junit)) {
  $xml = @simplexml_load_file($junit);
  if ($xml) {
    foreach ($xml->xpath('//testsuite') as $suite) {
      if ((string) $suite['name'] === '') {
        continue;
      }
    }
    $suites = $xml->xpath('/testsuites/testsuite');
    if ($suites) {
      $root_suite = $suites[0];
      $tests = (int) $root_suite['tests'];
      $assertions = (int) $root_suite['assertions'];
      $failures = (int) $root_suite['failures'];
      $errors = (int) $root_suite['errors'];
      $skipped = (int) $root_suite['skipped'];
    }
  }
}

$text = is_file($log) ? file_get_contents($log) : '';
if (preg_match('/Tests: (\d+), Assertions: (\d+)/', $text, $match)) {
  $tests = (int) $match[1];
  $assertions = (int) $match[2];
}
if (preg_match('/Skipped: (\d+)/', $text, $match)) {
  $skipped = (int) $match[1];
}
if (preg_match('/Failures: (\d+)/', $text, $match)) {
  $failures = (int) $match[1];
}
if (preg_match('/Errors: (\d+)/', $text, $match)) {
  $errors = (int) $match[1];
}

$summary = [
  'tests' => $tests,
  'assertions' => $assertions,
  'failures' => $failures,
  'errors' => $errors,
  'skipped' => $skipped,
  'passed' => max(0, $tests - $failures - $errors - $skipped),
];
file_put_contents($out, json_encode($summary, JSON_PRETTY_PRINT) . "\n");
fwrite(STDOUT, json_encode($summary) . "\n");
