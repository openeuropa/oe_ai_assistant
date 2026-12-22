<?php

declare(strict_types=1);

namespace Drupal\Tests\schema_builder\Unit\Trace;

use Drupal\Component\Plugin\PluginInspectionInterface;
use Drupal\Core\Field\FieldDefinitionInterface;
use Drupal\schema_builder\Context\FieldContext;
use Drupal\schema_builder\Context\Options;
use Drupal\schema_builder\Schema\FieldNode;
use Drupal\schema_builder\Schema\ItemNode;
use Drupal\schema_builder\Trace\SchemaTrace;
use Drupal\schema_builder\Trace\TraceFormatter;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests TraceFormatter.
 */
#[Group('schema_builder')]
class TraceFormatterTest extends UnitTestCase {

  /**
   * Tests that the text contains replaced values and idle builders.
   */
  public function testFormat(): void {
    $definition = $this->createStub(FieldDefinitionInterface::class);
    $definition->method('getName')->willReturn('title');
    $context = new FieldContext('node', 'news', $definition, [], Options::fromList([]));

    $trace = new SchemaTrace();
    $first = (new FieldNode(new ItemNode()))->withDescription('Title');
    $trace->record($this->builder('first', 0), $context, $first, $first->withDescription('Other'));
    // The same change occurs again when another field references the bundle.
    $trace->record($this->builder('first', 0), $context, $first, $first->withDescription('Other'));
    $trace->record($this->builder('idle', 5.5), $context, $first, $first);

    $this->assertSame(<<<'TEXT'
node:news title
  description = "Other" [first, weight 0] (was "Title")

Builders that ran and changed nothing: idle
TEXT, (new TraceFormatter())->format($trace));
  }

  /**
   * Creates a builder with an ID and a weight.
   *
   * @param string $id
   *   The plugin ID.
   * @param float $weight
   *   The weight.
   *
   * @return \Drupal\Component\Plugin\PluginInspectionInterface
   *   The builder.
   */
  private function builder(string $id, float $weight): PluginInspectionInterface {
    $builder = $this->createStub(PluginInspectionInterface::class);
    $builder->method('getPluginId')->willReturn($id);
    $builder->method('getPluginDefinition')->willReturn(['weight' => $weight]);

    return $builder;
  }

}
