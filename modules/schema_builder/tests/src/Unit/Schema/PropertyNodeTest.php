<?php

declare(strict_types=1);

namespace Drupal\Tests\schema_builder\Unit\Schema;

use Drupal\schema_builder\Schema\Format;
use Drupal\schema_builder\Schema\JsonType;
use Drupal\schema_builder\Schema\PropertyNode;
use Drupal\schema_builder\Schema\SchemaConflictException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * Tests the merge rules of PropertyNode.
 */
#[Group('schema_builder')]
class PropertyNodeTest extends TestCase {

  /**
   * Tests that a second value follows the merge rule of the keyword.
   */
  #[DataProvider('mergeProvider')]
  public function testMerge(string $method, string $property, mixed $first, mixed $second, mixed $expected): void {
    $node = (new PropertyNode())->$method($first)->$method($second);
    $this->assertSame($expected, $node->$property);
  }

  /**
   * Provides the merge cases.
   */
  public static function mergeProvider(): array {
    return [
      'enum keeps shared values in first-list order' => [
        'withEnum',
        'enum',
        ['c', 'a', 'b'],
        ['b', 'c', 'x'],
        ['c', 'b'],
      ],
      'enum with no shared value is empty' => ['withEnum', 'enum', ['a'], ['b'], []],
      'min length, larger wins' => ['withMinLength', 'minLength', 2, 5, 5],
      'min length, smaller loses' => ['withMinLength', 'minLength', 5, 2, 5],
      'minimum, larger wins' => ['withMinimum', 'minimum', 1, 3, 3],
      'minimum, smaller loses' => ['withMinimum', 'minimum', 3, 1, 3],
      'min items, larger wins' => ['withMinItems', 'minItems', 1, 2, 2],
      'min items, smaller loses' => ['withMinItems', 'minItems', 2, 1, 2],
      'max length, smaller wins' => ['withMaxLength', 'maxLength', 10, 4, 4],
      'max length, larger loses' => ['withMaxLength', 'maxLength', 4, 10, 4],
      'maximum, smaller wins' => ['withMaximum', 'maximum', 9, 7, 7],
      'maximum, larger loses' => ['withMaximum', 'maximum', 7, 9, 7],
      'max items, smaller wins' => ['withMaxItems', 'maxItems', 5, 3, 3],
      'max items, larger loses' => ['withMaxItems', 'maxItems', 3, 5, 3],
    ];
  }

  /**
   * Tests that a different second value throws.
   */
  #[DataProvider('conflictProvider')]
  public function testConflict(string $method, mixed $first, mixed $second, string $keyword): void {
    $node = (new PropertyNode())->$method($first);
    $this->expectException(SchemaConflictException::class);
    // The message names the keyword.
    $this->expectExceptionMessage('"' . $keyword . '"');
    $node->$method($second);
  }

  /**
   * Provides the conflict cases.
   */
  public static function conflictProvider(): array {
    return [
      'type' => ['withType', JsonType::String, JsonType::Integer, 'type'],
      'const' => ['withConst', 'a', 'b', 'const'],
      'const NULL then FALSE' => ['withConst', NULL, FALSE, 'const'],
      'pattern' => ['withPattern', '^a$', '^b$', 'pattern'],
      'not pattern' => ['withNotPattern', '^a$', '^b$', 'notPattern'],
      'format' => ['withFormat', Format::Email, Format::Uuid, 'format'],
    ];
  }

  /**
   * Tests that the same second value does not throw.
   */
  #[DataProvider('sameValueProvider')]
  public function testSameValue(string $method, mixed $value): void {
    $node = (new PropertyNode())->$method($value)->$method($value);
    $this->assertInstanceOf(PropertyNode::class, $node);
  }

  /**
   * Provides values that two calls set to the same thing.
   */
  public static function sameValueProvider(): array {
    return [
      'type' => ['withType', JsonType::String],
      'const string' => ['withConst', 'a'],
      'const NULL' => ['withConst', NULL],
      'const FALSE' => ['withConst', FALSE],
      'pattern' => ['withPattern', '^a$'],
      'not pattern' => ['withNotPattern', '^a$'],
      'format' => ['withFormat', Format::Uuid],
    ];
  }

  /**
   * Tests that a constant of NULL counts as set.
   */
  public function testConstNullIsSet(): void {
    $node = (new PropertyNode())->withConst(NULL);
    $this->assertTrue($node->hasConst);
    $this->assertNull($node->const);
    $this->assertFalse((new PropertyNode())->hasConst);
  }

  /**
   * Tests that withoutConst() removes the constant.
   */
  public function testWithoutConst(): void {
    $node = (new PropertyNode())->withConst('draft')->withoutConst();
    $this->assertFalse($node->hasConst);

    // After the removal, a different constant does not cause a conflict.
    $this->assertSame('published', $node->withConst('published')->const);
  }

  /**
   * Tests that a with...() call does not change the original node.
   */
  public function testOriginalDoesNotChange(): void {
    $original = (new PropertyNode())->withType(JsonType::String)->withMinLength(1);
    $changed = $original->withMinLength(3)->withConst('a');
    $this->assertSame(1, $original->minLength);
    $this->assertFalse($original->hasConst);
    $this->assertSame(3, $changed->minLength);
  }

}
