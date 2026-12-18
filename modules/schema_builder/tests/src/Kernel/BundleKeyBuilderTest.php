<?php

declare(strict_types=1);

namespace Drupal\Tests\schema_builder\Kernel;

use Drupal\KernelTests\KernelTestBase;
use Drupal\schema_builder\SchemaBuilderInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests the bundle column that BundleKeyBuilder sets.
 */
#[Group('schema_builder')]
class BundleKeyBuilderTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'system',
    'user',
    'field',
    'filter',
    'text',
    'serialization',
    'entity_test',
    'schema_builder',
  ];

  /**
   * Tests that the bundle name is in the correct column.
   */
  #[DataProvider('providerBundleColumn')]
  public function testBundleColumn(string $entityTypeId, string $column, string $wrongColumn): void {
    $schema = $this->container->get(SchemaBuilderInterface::class)->get($entityTypeId, 'alpha');
    $bundle = $schema['properties']['type'];

    $this->assertSame('alpha', $bundle['items']['properties'][$column]['const']);
    $this->assertSame(1, $bundle['maxItems']);
    $this->assertArrayNotHasKey($wrongColumn, $bundle['items']['properties']);
  }

  /**
   * Provides the entity type, the correct column and the wrong column.
   */
  public static function providerBundleColumn(): array {
    return [
      'string bundle field' => ['entity_test', 'value', 'target_id'],
      'entity reference bundle field' => ['entity_test_with_bundle', 'target_id', 'value'],
    ];
  }

}
