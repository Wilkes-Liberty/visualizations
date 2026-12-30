<?php

declare(strict_types=1);

namespace Drupal\Tests\visualizations\Functional;

use Drupal\Tests\BrowserTestBase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Exercises the administrative form independently of draft and provider access.
 *
 * @group visualizations
 */
#[Group('visualizations')]
#[RunTestsInSeparateProcesses]
final class AttributeTableSettingsFormTest extends BrowserTestBase {

  private const PATH = 'admin/config/media/visualizations/attribute-tables';
  private const CONFIG = 'visualizations.attribute_table.settings';
  private const PERMISSION = 'administer visualization attribute table limits';

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['block', 'visualizations'];

  /**
   * {@inheritdoc}
   */
  protected $defaultTheme = 'stark';

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->drupalPlaceBlock('system_main_block');
    $this->drupalPlaceBlock('system_messages_block');
  }

  /**
   * Administrative navigation observes the dedicated permission.
   */
  public function testAccessAndDiscovery(): void {
    $this->container->get('module_installer')->install(['visualizations_providers']);
    $assert = $this->assertSession();
    $this->drupalGet(self::PATH);
    $assert->statusCodeEquals(403);
    $this->drupalLogin($this->drupalCreateUser([
      'access administration pages',
      'access visualization reports',
      'review visualization attribute tables',
      'draft visualization attribute tables',
      'administer public visualizations',
    ]));
    $this->drupalGet(self::PATH);
    $assert->statusCodeEquals(403);
    $this->drupalGet('admin/config/media');
    $assert->linkNotExists('Visualization attribute table limits');
    $assert->linkExists('Public charts, maps and reports');

    $this->drupalLogin($this->drupalCreateUser([
      'access administration pages',
      'administer modules',
      self::PERMISSION,
    ]));
    $this->drupalGet('admin/modules');
    $assert->elementExists('css', 'a[href$="/' . self::PATH . '"]');
    $this->drupalGet('admin/config/media');
    $assert->linkNotExists('Public charts, maps and reports');
    $this->clickLink('Visualization attribute table limits');
    $assert->statusCodeEquals(200);
    $assert->addressEquals(self::PATH);
    $this->drupalGet('admin/config/media/visualizations/providers');
    $assert->statusCodeEquals(403);
  }

  /**
   * Only whole numbers pass and a single invalid value prevents all writes.
   */
  public function testLimits(): void {
    $this->drupalLogin($this->drupalCreateUser([self::PERMISSION]));
    $this->drupalGet(self::PATH);
    $assert = $this->assertSession();
    $assert->statusCodeEquals(200);
    $assert->fieldValueEquals('Maximum rows', '500');
    $assert->fieldValueEquals('Maximum columns', '32');
    $assert->fieldValueEquals('Maximum field width in bytes', '254');
    $assert->fieldValueEquals('Maximum DBF size in bytes', '1048576');
    $this->submitForm([
      'max_rows' => '2000',
      'max_columns' => '64',
      'max_field_length' => '254',
      'max_file_bytes' => '4194304',
    ], 'Save configuration');
    $assert->pageTextContains('The configuration options have been saved.');
    $saved = $this->config(self::CONFIG)->getRawData();
    $this->assertSame(2000, $saved['max_rows']);
    $this->assertSame(64, $saved['max_columns']);
    $this->assertSame(254, $saved['max_field_length']);
    $this->assertSame(4194304, $saved['max_file_bytes']);

    foreach ([
      ['max_rows' => '2001', 'max_columns' => '65', 'max_field_length' => '255', 'max_file_bytes' => '4194305'],
      ['max_rows' => '0', 'max_columns' => '-1', 'max_field_length' => '1.5', 'max_file_bytes' => '64'],
      ['max_rows' => '1e2'],
    ] as $invalid) {
      $this->drupalGet(self::PATH);
      // Include a valid change when the column limit is not under test.
      $this->submitForm($invalid + ['max_columns' => '12'], 'Save configuration');
      foreach (array_keys($invalid) as $key) {
        $assert->elementExists('css', 'input[name="' . $key . '"][aria-invalid="true"]');
      }
      $this->assertSame($saved, $this->config(self::CONFIG)->getRawData());
    }
    $this->drupalGet(self::PATH);
    $this->submitForm([
      'max_rows' => '1',
      'max_columns' => '1',
      'max_field_length' => '1',
      'max_file_bytes' => '65',
    ], 'Save configuration');
    $assert->pageTextContains('The configuration options have been saved.');
    $this->assertSame(1, $this->config(self::CONFIG)->get('max_rows'));
    $this->assertSame(65, $this->config(self::CONFIG)->get('max_file_bytes'));
  }

  /**
   * Preserve deployment overrides and retain larger saved values by default.
   */
  public function testOverrides(): void {
    $this->config(self::CONFIG)->set('max_columns', 90)->save();
    $settings['config'][self::CONFIG]['max_rows'] = (object) [
      'value' => 4700,
      'required' => TRUE,
    ];
    $this->writeSettings($settings);
    $this->drupalLogin($this->drupalCreateUser([self::PERMISSION]));
    $this->drupalGet(self::PATH);
    $assert = $this->assertSession();
    $assert->pageTextContains('A configuration override sets this value to 4700.');
    $assert->elementExists('css', 'input[name="max_rows"][disabled]');
    $assert->pageTextContains('The saved value is 90.');
    $assert->fieldValueEquals('max_columns', '');
    $this->submitForm(['max_file_bytes' => '1024'], 'Save configuration');
    $assert->pageTextContains('The configuration options have been saved.');
    $saved = $this->config(self::CONFIG);
    $this->assertSame(500, $saved->get('max_rows'));
    $this->assertSame(90, $saved->get('max_columns'));
    $this->assertSame(1024, $saved->get('max_file_bytes'));
    $this->submitForm(['max_columns' => '24'], 'Save configuration');
    $this->assertSame(24, $this->config(self::CONFIG)->get('max_columns'));

    // Fully managed settings have no save action.
    foreach (['max_columns' => 24, 'max_field_length' => 300, 'max_file_bytes' => 8192] as $key => $value) {
      $settings['config'][self::CONFIG][$key] = (object) [
        'value' => $value,
        'required' => TRUE,
      ];
    }
    $this->writeSettings($settings);
    $this->drupalGet(self::PATH);
    $assert->buttonNotExists('Save configuration');
    $assert->pageTextContains('The reader accepts fields up to 254 bytes');
    $assert->elementExists('css', 'input[name="max_field_length"][value="300"][disabled]');
  }

}
