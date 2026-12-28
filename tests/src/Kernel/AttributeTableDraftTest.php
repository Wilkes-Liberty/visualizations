<?php

declare(strict_types=1);

namespace Drupal\Tests\visualizations\Kernel;

use Drupal\KernelTests\KernelTestBase;
use Drupal\Tests\SchemaCheckTestTrait;
use Drupal\Tests\user\Traits\UserCreationTrait;
use Drupal\visualizations\DbfTable;
use Drupal\visualizations\Entity\AttributeTable;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Saves selected columns as an unpublished table and escapes them on render.
 *
 * @group visualizations
 */
#[Group('visualizations')]
#[RunTestsInSeparateProcesses]
final class AttributeTableDraftTest extends KernelTestBase {

  use SchemaCheckTestTrait;
  use UserCreationTrait;

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'system',
    'user',
    'field',
    'file',
    'image',
    'media',
    'node',
    'text',
    'filter',
    'layout_discovery',
    'layout_builder',
    'visualizations',
  ];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installEntitySchema('user');
    $this->installEntitySchema('visualization_attribute_table');
    $this->installConfig(['visualizations']);
  }

  /**
   * Configuration bounds are typed and installed.
   */
  public function testSettingsSchema(): void {
    $this->assertConfigSchema(
      $this->container->get('config.typed'),
      'visualizations.attribute_table.settings',
      $this->config('visualizations.attribute_table.settings')->get(),
    );
  }

  /**
   * A draft stores only the selected columns and stays unpublished.
   */
  public function testSaveDraftNeverPublishes(): void {
    $author = $this->createUser(['draft visualization attribute tables']);
    $table = new DbfTable(
      [
        ['name' => 'NAME', 'type' => 'C', 'length' => 10],
        ['name' => 'KIND', 'type' => 'C', 'length' => 8],
      ],
      [
        ['NAME' => '<script>x</script>', 'KIND' => 'Park'],
      ],
    );
    $entity = $this->container->get('visualizations.attribute_table_draft')->saveDraft(
      $table,
      'District parks',
      'One row per park with its kind.',
      $author,
    );
    $this->assertFalse($entity->isPublished());
    $this->assertSame(['NAME', 'KIND'], array_column($entity->getColumns(), 'name'));
    $this->assertSame('<script>x</script>', $entity->getRows()[0]['NAME']);
    $this->assertGreaterThan(0, (int) $entity->id());
  }

  /**
   * Creating with published status still stores an unpublished entity.
   */
  public function testPresaveForcesNewEntitiesUnpublished(): void {
    $author = $this->createUser(['draft visualization attribute tables']);
    $entity = AttributeTable::create([
      'caption' => 'Should stay draft',
      'summary' => 'Created with a published flag that must be ignored.',
      'columns' => '[]',
      'rows' => '[]',
      'uid' => $author->id(),
      'status' => TRUE,
    ]);
    $entity->setPublished();
    $entity->save();
    $this->assertFalse($entity->isPublished());
  }

  /**
   * Render arrays expose caption, column scope and a summary, and escape cells.
   */
  public function testAccessibleRenderArray(): void {
    $author = $this->createUser(['draft visualization attribute tables']);
    $entity = $this->container->get('visualizations.attribute_table_draft')->saveDraft(
      new DbfTable(
        [['name' => 'NAME', 'type' => 'C', 'length' => 10]],
        [['NAME' => '<img src=x onerror=alert(1)>']],
      ),
      'Park names',
      'Lists each park in the scanned layer.',
      $author,
    );
    $build = $entity->toRenderable();
    $this->assertSame('Lists each park in the scanned layer.', $build['summary']['text']['#plain_text']);
    $this->assertSame('Park names', $build['table']['#caption']['#plain_text']);
    $this->assertSame('col', $build['table']['#header'][0]['scope']);
    $this->assertSame('<img src=x onerror=alert(1)>', $build['table']['#rows'][0][0]['data']['#plain_text']);
    $this->assertSame($build['summary']['#attributes']['id'], $build['table']['#attributes']['aria-describedby']);
    $html = (string) $this->container->get('renderer')->renderRoot($build);
    $this->assertStringContainsString('<caption>', $html);
    $this->assertStringContainsString('scope="col"', $html);
    $this->assertStringContainsString('aria-describedby=', $html);
    $this->assertStringNotContainsString('<img src=x', $html);
    $this->assertStringContainsString('&lt;img src=x', $html);
  }

  /**
   * An empty caption is refused so a table cannot be saved without a name.
   */
  public function testEmptyCaptionRejected(): void {
    $author = $this->createUser(['draft visualization attribute tables']);
    $this->expectException(\RuntimeException::class);
    $this->container->get('visualizations.attribute_table_draft')->saveDraft(
      new DbfTable([['name' => 'NAME', 'type' => 'C', 'length' => 4]], [['NAME' => 'Park']]),
      '   ',
      'A summary.',
      $author,
    );
  }

}
