<?php

declare(strict_types=1);

namespace Drupal\Tests\schema_builder\Kernel;

use Drupal\field\Entity\FieldConfig;
use Drupal\field\Entity\FieldStorageConfig;
use Drupal\KernelTests\KernelTestBase;
use Drupal\schema_builder\Context\Options;
use Drupal\schema_builder\SchemaBuilderInterface;
use Drupal\schema_builder_test\Option\Marker;
use Drupal\schema_builder_test\Option\Other;
use Drupal\schema_builder_test\Option\Unused;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests that the schema builder runs a rule only when its options are passed.
 */
#[Group('schema_builder')]
class OptionsTest extends KernelTestBase {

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
   * Tests that a rule does not run without the option it requires.
   */
  public function testRuleDoesNotRunWithoutItsOption(): void {
    $schema = $this->container->get(SchemaBuilderInterface::class)->get('entity_test', 'alpha');

    $this->assertNotSame('Marked', $schema['properties']['name']['description']);
  }

  /**
   * Tests that a rule runs when the caller passes the option it requires.
   */
  public function testRuleRunsWithItsOption(): void {
    $schema = $this->container->get(SchemaBuilderInterface::class)->get('entity_test', 'alpha', [new Marker()]);

    $this->assertSame('Marked', $schema['properties']['name']['description']);
  }

  /**
   * Tests that an option that no rule declares throws.
   */
  public function testUndeclaredOptionThrows(): void {
    $this->expectException(\InvalidArgumentException::class);
    $this->expectExceptionMessage(Unused::class);

    $this->container->get(SchemaBuilderInterface::class)->get('entity_test', 'alpha', [new Unused()]);
  }

  /**
   * Tests that two objects of one class throw.
   */
  public function testDuplicateOptionClassThrows(): void {
    $this->expectException(\InvalidArgumentException::class);
    $this->expectExceptionMessage(Marker::class);

    $this->container->get(SchemaBuilderInterface::class)->get('entity_test', 'alpha', [new Marker(), new Marker()]);
  }

  /**
   * Tests that a rule with an optional option runs with and without it.
   */
  public function testUsesOptionIsOptional(): void {
    $builder = $this->container->get(SchemaBuilderInterface::class);

    $without = $builder->get('entity_test', 'alpha');
    $with = $builder->get('entity_test', 'alpha', [new Other()]);

    $this->assertSame('Plain', $without['properties']['name']['description']);
    $this->assertSame('Other', $with['properties']['name']['description']);
  }

  /**
   * Tests that a rule that requires two options runs only with both.
   */
  public function testRuleWithTwoRequiredOptions(): void {
    $builder = $this->container->get(SchemaBuilderInterface::class);

    $marker = $builder->get('entity_test', 'alpha', [new Marker()]);
    $this->assertSame('Marked', $marker['properties']['name']['description']);

    $other = $builder->get('entity_test', 'alpha', [new Other()]);
    $this->assertSame('Other', $other['properties']['name']['description']);

    $both = $builder->get('entity_test', 'alpha', [new Marker(), new Other()]);
    $this->assertSame('Both', $both['properties']['name']['description']);
  }

  /**
   * Tests that bundle() uses an option that with() adds.
   */
  public function testBundleUsesAddedOption(): void {
    $options = Options::fromList([])->with(new Marker());

    $node = $this->container->get(SchemaBuilderInterface::class)->bundle('entity_test', 'alpha', $options);

    $this->assertSame('Marked', $node->fields['name']->description);
  }

  /**
   * Tests that the builders of a referenced bundle can use the options.
   */
  public function testOptionReachesReferencedBundle(): void {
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

    $node = $this->container->get(SchemaBuilderInterface::class)->bundle('entity_test', 'beta', Options::fromList([new Marker()]));

    $choice = $node->fields['field_child']->item->choices[0] ?? NULL;
    $this->assertNotNull($choice);
    $this->assertSame('Marked', $choice->fields['name']->description);
  }

}
