<?php

declare(strict_types=1);

namespace Drupal\Tests\schema_builder\Unit\Schema;

use Drupal\schema_builder\Schema\BundleNode;
use Drupal\schema_builder\Schema\FieldNode;
use Drupal\schema_builder\Schema\ItemNode;
use Drupal\schema_builder\Schema\JsonType;
use Drupal\schema_builder\Schema\PropertyNode;
use Drupal\schema_builder\Schema\SchemaConflictException;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * Tests ItemNode and FieldNode.
 */
#[Group('schema_builder')]
class ItemNodeTest extends TestCase {

  /**
   * Creates an item with two columns.
   */
  private function item(): ItemNode {
    return new ItemNode(
      ['value' => new PropertyNode(), 'format' => new PropertyNode()],
      ['value', 'format'],
      'value',
    );
  }

  /**
   * Tests that withProperty changes one column.
   */
  public function testWithProperty(): void {
    $item = $this->item();
    $changed = $item->withProperty('value', static fn (PropertyNode $p): PropertyNode => $p->withType(JsonType::String));
    $this->assertSame(JsonType::String, $changed->properties['value']->type);
    $this->assertNull($item->properties['value']->type);
  }

  /**
   * Tests that withMainProperty changes the main column.
   */
  public function testWithMainProperty(): void {
    $changed = $this->item()->withMainProperty(static fn (PropertyNode $p): PropertyNode => $p->withMinLength(2));
    $this->assertSame(2, $changed->properties['value']->minLength);
    $this->assertNull($changed->properties['format']->minLength);
  }

  /**
   * Tests that withMainProperty throws when there is no main column.
   */
  public function testNoMainProperty(): void {
    $this->expectException(SchemaConflictException::class);
    (new ItemNode())->withMainProperty(static fn (PropertyNode $p): PropertyNode => $p);
  }

  /**
   * Tests that an unknown column throws.
   */
  public function testUnknownColumn(): void {
    $item = $this->item();
    $calls = [
      static fn () => $item->withProperty('x', static fn (PropertyNode $p): PropertyNode => $p),
      static fn () => $item->withoutProperty('x'),
      static fn () => $item->withRequired('x'),
    ];
    foreach ($calls as $call) {
      try {
        $call();
        $this->fail('A SchemaConflictException is expected.');
      }
      catch (SchemaConflictException $e) {
        $this->assertStringContainsString('"x"', $e->getMessage());
      }
    }
  }

  /**
   * Tests that withoutProperty also removes the column from required.
   */
  public function testWithoutProperty(): void {
    $item = $this->item();
    $changed = $item->withoutProperty('value');
    $this->assertFalse($changed->hasProperty('value'));
    $this->assertSame(['format'], $changed->required);
    $this->assertTrue($item->hasProperty('value'));
    $this->assertSame(['value', 'format'], $item->required);
  }

  /**
   * Tests that withRequired adds a column once.
   */
  public function testWithRequiredOnce(): void {
    $item = new ItemNode(['a' => new PropertyNode()]);
    $this->assertSame(['a'], $item->withRequired('a')->withRequired('a')->required);
  }

  /**
   * Tests that withChoices makes a choice with no columns.
   */
  public function testWithChoices(): void {
    $item = $this->item();
    $bundle = new BundleNode('node', 'page');
    $choice = $item->withChoices([$bundle]);
    $this->assertTrue($choice->isChoice());
    $this->assertSame([], $choice->properties);
    $this->assertSame([], $choice->required);
    $this->assertSame([$bundle], $choice->choices);
    $this->assertFalse($item->isChoice());
  }

  /**
   * Tests the merge rules of FieldNode.
   */
  public function testFieldNode(): void {
    $field = new FieldNode(new ItemNode());
    $changed = $field->withMinItems(1)->withMinItems(3)->withMinItems(2)
      ->withMaxItems(9)->withMaxItems(4)->withMaxItems(6)
      ->withDescription('a')->withDescription('b');
    $this->assertSame(3, $changed->minItems);
    $this->assertSame(4, $changed->maxItems);
    $this->assertSame('b', $changed->description);
    $this->assertNull($field->minItems);
    $this->assertNull($field->description);
  }

  /**
   * Tests that withItem changes the item.
   */
  public function testFieldWithItem(): void {
    $field = new FieldNode($this->item());
    $changed = $field->withItem(static fn (ItemNode $i): ItemNode => $i->withoutProperty('format'));
    $this->assertFalse($changed->item->hasProperty('format'));
    $this->assertTrue($field->item->hasProperty('format'));
  }

}
