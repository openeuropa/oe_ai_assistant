<?php

declare(strict_types=1);

namespace Drupal\Tests\schema_builder\Kernel;

use Drupal\KernelTests\KernelTestBase;
use Drupal\schema_builder\SchemaBuilderInterface;
use Drupal\schema_builder\Trace\SchemaTrace;
use Drupal\schema_builder\Trace\TraceFormatter;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests the trace of the changes that the builders make.
 */
#[Group('schema_builder')]
class SchemaTraceTest extends KernelTestBase {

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
    'schema_builder',
    'schema_builder_test_entity',
  ];

  /**
   * Tests that a trace does not change the schema.
   */
  public function testSchemaIsTheSame(): void {
    $builder = $this->container->get(SchemaBuilderInterface::class);

    $this->assertSame(
      $builder->get('schema_builder_test_entity', 'parent'),
      $builder->get('schema_builder_test_entity', 'parent', [new SchemaTrace()]),
    );
  }

  /**
   * Tests that the text contains the changes of each field and its builder.
   */
  public function testText(): void {
    $trace = new SchemaTrace();
    $this->container->get(SchemaBuilderInterface::class)->get('schema_builder_test_entity', 'parent', [$trace]);
    $text = (new TraceFormatter())->format($trace);

    $this->assertStringContainsString(<<<'TEXT'
schema_builder_test_entity:parent name
  items.properties.value.type = "string" [data_type, weight -10]
  items.properties.value.maxLength = 64 [length, weight 0]
  items.required = ["value"] [item_structure, weight -60]
  minItems = 1 [field_structure, weight -60]
  maxItems = 1 [field_structure, weight -60]
  description = "Name" [field_description, weight 0]

TEXT, $text);
    $this->assertStringContainsString("schema_builder_test_entity:parent excluded\n", $text);
    $this->assertStringContainsString('  field removed [schema_builder_test_entity_excluded_field, weight 100]', $text);
    $this->assertStringContainsString('  items.oneOf = ["schema_builder_test_entity:child"] [reference, weight 50]', $text);
    $this->assertStringContainsString('  items.properties.entity removed [internal_property, weight -100]', $text);
    // The trace includes the fields of the referenced bundle.
    $this->assertStringContainsString("schema_builder_test_entity:child email\n", $text);
    $this->assertStringContainsString('  items.properties.value.format = "email" [string_format, weight 0]', $text);
  }

  /**
   * Tests that a run without changes has an entry with no changes.
   */
  public function testRunWithoutChanges(): void {
    $trace = new SchemaTrace();
    $this->container->get(SchemaBuilderInterface::class)->get('schema_builder_test_entity', 'child', [$trace]);

    foreach ($trace->getEntries() as $entry) {
      if ($entry->builderId === 'bundle_key' && $entry->fieldName === 'name') {
        $this->assertSame([], $entry->changes);
        $this->assertFalse($entry->fieldRemoved);
        return;
      }
    }
    $this->fail('The trace has no entry for the bundle_key builder on the name field.');
  }

}
