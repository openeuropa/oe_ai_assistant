<?php

declare(strict_types=1);

namespace Drupal\Tests\schema_builder\Kernel;

use Drupal\Core\Hook\Attribute\Hook;
use Drupal\field\Entity\FieldConfig;
use Drupal\field\Entity\FieldStorageConfig;
use Drupal\KernelTests\KernelTestBase;
use Drupal\schema_builder\Plugin\FieldItemSchemaBuilderManager;
use Drupal\schema_builder\Plugin\FieldSchemaBuilderManager;
use Drupal\schema_builder\Plugin\PropertySchemaBuilderManager;
use Drupal\schema_builder\Schema\SchemaConflictException;
use Drupal\schema_builder\SchemaBuilderInterface;
use Drupal\schema_builder_test\EntityTypeDescriptionBuilder;
use Drupal\schema_builder_test\Option\Conflict;
use Drupal\schema_builder_test\Plugin\SchemaBuilder\Property\ConflictBuilder;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests how the schema builder finds, sorts and runs the builder plugins.
 */
#[Group('schema_builder')]
class BuilderPluginsTest extends KernelTestBase {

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
    'entity_reference_revisions',
    'schema_builder',
    'schema_builder_test',
  ];

  /**
   * The changes the alter hook makes, keyed by plugin ID.
   *
   * NULL removes the plugin.
   */
  private array $changes = [];

  /**
   * The levels whose alter hook was called.
   */
  private array $calledHooks = [];

  /**
   * Implements hook_schema_builder_field_info_alter().
   */
  #[Hook('schema_builder_field_info_alter')]
  public function fieldInfoAlter(array &$definitions): void {
    $this->calledHooks[] = 'field';
    foreach ($this->changes as $id => $change) {
      if ($change === NULL) {
        unset($definitions[$id]);
        continue;
      }
      $definitions[$id] = $change + $definitions[$id];
    }
  }

  /**
   * Implements hook_schema_builder_item_info_alter().
   */
  #[Hook('schema_builder_item_info_alter')]
  public function itemInfoAlter(array &$definitions): void {
    $this->calledHooks[] = 'item';
  }

  /**
   * Implements hook_schema_builder_property_info_alter().
   */
  #[Hook('schema_builder_property_info_alter')]
  public function propertyInfoAlter(array &$definitions): void {
    $this->calledHooks[] = 'property';
  }

  /**
   * Tests that builders are sorted by weight and then by ID.
   */
  public function testOrder(): void {
    $ids = array_keys($this->container->get(PropertySchemaBuilderManager::class)->getDefinitions());

    $this->assertSame([
      'data_type',
      'choice',
      'constant',
      'count',
      'length',
      'pattern',
      'range',
      'schema_builder_test_conflict',
      'string_format',
      'field_settings',
      'schema_builder_test_link_uri',
    ], $ids);
  }

  /**
   * Tests that a changed weight changes the order.
   */
  public function testAlterWeight(): void {
    $this->alter(['bundle_key' => ['weight' => -100]]);

    $ids = array_keys($this->container->get(FieldSchemaBuilderManager::class)->getDefinitions());
    $this->assertSame('bundle_key', $ids[0]);
  }

  /**
   * Tests that a removed builder does not run.
   */
  public function testRemoveBuilder(): void {
    $this->assertSame('The ID of the associated user.', $this->description('user_id'));

    $this->alter(['field_description' => NULL]);

    $this->assertNull($this->description('user_id'));
  }

  /**
   * Tests that a class that replaces a builder runs and gets its services.
   */
  public function testReplaceBuilder(): void {
    // Create the original builder first.
    $this->description('user_id');

    $this->alter(['field_description' => ['class' => EntityTypeDescriptionBuilder::class]]);

    $this->assertSame('Test entity', $this->description('user_id'));
  }

  /**
   * Tests that the definitions are cleared with the core plugin caches.
   *
   * Core clears these caches when a module is installed.
   */
  public function testCoreClearsDefinitions(): void {
    $managers = [
      FieldSchemaBuilderManager::class,
      FieldItemSchemaBuilderManager::class,
      PropertySchemaBuilderManager::class,
    ];
    foreach ($managers as $manager) {
      $this->container->get($manager)->getDefinitions();
    }
    $this->calledHooks = [];

    $this->container->get('plugin.cache_clearer')->clearCachedDefinitions();
    foreach ($managers as $manager) {
      $this->container->get($manager)->getDefinitions();
    }

    $this->assertSame(['field', 'item', 'property'], $this->calledHooks);
  }

  /**
   * Tests that a conflict in a referenced bundle names its own field.
   */
  public function testConflictMessage(): void {
    FieldStorageConfig::create([
      'field_name' => 'field_child',
      'entity_type' => 'entity_test',
      'type' => 'entity_reference_revisions',
      'settings' => ['target_type' => 'entity_test'],
    ])->save();
    FieldConfig::create([
      'field_name' => 'field_child',
      'entity_type' => 'entity_test',
      'bundle' => 'beta',
      'settings' => ['handler_settings' => ['target_bundles' => ['alpha' => 'alpha']]],
    ])->save();

    $this->expectException(SchemaConflictException::class);
    $this->expectExceptionMessageMatches('/^' . preg_quote(ConflictBuilder::class . ' failed for entity type "entity_test", bundle "alpha", field "name", column "value": ', '/') . '/');

    $this->container->get(SchemaBuilderInterface::class)->get('entity_test', 'beta', [new Conflict()]);
  }

  /**
   * Changes the definitions of the field builders.
   *
   * @param array $changes
   *   The changed keys of each definition, or NULL to remove it.
   */
  private function alter(array $changes): void {
    $this->changes = $changes;
    $this->container->get(FieldSchemaBuilderManager::class)->clearCachedDefinitions();
  }

  /**
   * Returns the description of a field in the schema.
   *
   * @param string $field
   *   The field name.
   *
   * @return string|null
   *   The description, or NULL when it is not set.
   */
  private function description(string $field): ?string {
    $schema = $this->container->get(SchemaBuilderInterface::class)->get('entity_test', 'alpha');

    return $schema['properties'][$field]['description'] ?? NULL;
  }

}
