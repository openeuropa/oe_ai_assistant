<?php

declare(strict_types=1);

namespace Drupal\Tests\schema_builder\Kernel;

use Drupal\KernelTests\KernelTestBase;
use Drupal\schema_builder\SchemaBuilderInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests that the schemas are the same as the fixtures.
 *
 * To write the fixtures again, set SCHEMA_BUILDER_UPDATE_FIXTURES=1.
 */
#[Group('schema_builder')]
class SchemaFixturesTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'system',
    'user',
    'field',
    'filter',
    'options',
    'text',
    'serialization',
    'entity_reference_revisions',
    'entity_test',
    'schema_builder',
    'schema_builder_test_entity',
  ];

  /**
   * Tests that the schema of a bundle is the same as its fixture.
   */
  #[DataProvider('providerSchema')]
  public function testSchema(string $entityTypeId, string $bundle): void {
    $schema = $this->container->get(SchemaBuilderInterface::class)->get($entityTypeId, $bundle);
    $file = dirname(__DIR__, 2) . "/fixtures/schemas/$entityTypeId.$bundle.json";

    if (getenv('SCHEMA_BUILDER_UPDATE_FIXTURES') === '1') {
      $json = json_encode($schema, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
      file_put_contents($file, $json . "\n");
      $this->markTestIncomplete("Fixture written to $file.");
    }

    $this->assertFileExists($file);
    // The key order in objects does not matter. The order in lists does.
    $expected = json_decode(file_get_contents($file), TRUE, 512, JSON_THROW_ON_ERROR);
    $this->assertSame(self::sortKeys($expected), self::sortKeys($schema));
  }

  /**
   * Sorts the keys of every associative array, and keeps the order of lists.
   */
  private static function sortKeys(array $data): array {
    foreach ($data as $key => $value) {
      if (is_array($value)) {
        $data[$key] = self::sortKeys($value);
      }
    }
    if (!array_is_list($data)) {
      ksort($data);
    }
    return $data;
  }

  /**
   * Provides the entity type and the bundle.
   */
  public static function providerSchema(): array {
    return [
      'schema_builder_test_entity parent' => ['schema_builder_test_entity', 'parent'],
      'schema_builder_test_entity child' => ['schema_builder_test_entity', 'child'],
      'entity_test alpha' => ['entity_test', 'alpha'],
      'entity_test_with_bundle alpha' => ['entity_test_with_bundle', 'alpha'],
    ];
  }

}
