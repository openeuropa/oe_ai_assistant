<?php

declare(strict_types=1);

namespace Drupal\Tests\schema_builder\Unit\Context;

use Drupal\schema_builder\Context\Options;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * Tests that Options accepts only valid lists of objects.
 */
#[Group('schema_builder')]
class OptionsTest extends TestCase {

  /**
   * Tests that a value that is not an object throws.
   */
  public function testNonObjectThrows(): void {
    $this->expectException(\InvalidArgumentException::class);

    Options::fromList(['template']);
  }

  /**
   * Tests that two objects of one class throw, and the message names it.
   */
  public function testDuplicateClassThrows(): void {
    $this->expectException(\InvalidArgumentException::class);
    $this->expectExceptionMessage(\ArrayObject::class);

    Options::fromList([new \ArrayObject(), new \ArrayObject()]);
  }

  /**
   * Tests that get(), has() and classes() read the objects.
   */
  public function testAccessors(): void {
    $first = new \ArrayObject();
    $second = new \stdClass();
    $options = Options::fromList([$first, $second]);

    $this->assertSame($first, $options->get(\ArrayObject::class));
    $this->assertNull($options->get(\SplStack::class));
    $this->assertTrue($options->has(\stdClass::class));
    $this->assertFalse($options->has(\SplStack::class));
    $this->assertSame([\ArrayObject::class, \stdClass::class], $options->classes());
  }

  /**
   * Tests that with() adds or replaces an object in a copy.
   */
  public function testWith(): void {
    $first = new \ArrayObject();
    $options = Options::fromList([$first]);

    $added = $options->with(new \stdClass());
    $this->assertSame($first, $added->get(\ArrayObject::class));
    $this->assertTrue($added->has(\stdClass::class));

    $second = new \ArrayObject();
    $this->assertSame($second, $options->with($second)->get(\ArrayObject::class));

    // The original options do not change.
    $this->assertSame($first, $options->get(\ArrayObject::class));
    $this->assertFalse($options->has(\stdClass::class));
  }

}
