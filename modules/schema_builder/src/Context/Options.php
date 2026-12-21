<?php

declare(strict_types=1);

namespace Drupal\schema_builder\Context;

/**
 * Contains the option objects a caller passes to the schema builder.
 *
 * The class of an object is its key, so one class can occur only once. An
 * object matches only its own class, not a parent class or an interface.
 */
final readonly class Options {

  /**
   * Class constructor.
   *
   * @param array<class-string, object> $objects
   *   The objects, keyed by class name.
   */
  private function __construct(private array $objects) {}

  /**
   * Creates the options from a list of objects.
   *
   * @param array $objects
   *   The values to check. Each must be an object.
   *
   * @throws \InvalidArgumentException
   *   Thrown when the list is not valid.
   *
   * @internal
   */
  public static function fromList(array $objects): self {
    $byClass = [];
    foreach ($objects as $object) {
      if (!is_object($object)) {
        throw new \InvalidArgumentException(sprintf('An option must be an object, %s given.', get_debug_type($object)));
      }
      if (isset($byClass[$object::class])) {
        throw new \InvalidArgumentException(sprintf('The option %s is passed more than once.', $object::class));
      }
      $byClass[$object::class] = $object;
    }

    return new self($byClass);
  }

  /**
   * Returns the object of a class, or NULL when the caller passed none.
   *
   * @param class-string<T> $class
   *   The class of the option object.
   *
   * @template T of object
   *
   * @return T|null
   *   The object, or NULL when the caller passed none of that class.
   */
  public function get(string $class): ?object {
    return $this->objects[$class] ?? NULL;
  }

  /**
   * Checks whether the caller passed an object of a class.
   */
  public function has(string $class): bool {
    return isset($this->objects[$class]);
  }

  /**
   * Returns a copy that contains the given object.
   *
   * The object replaces the existing object of the same class.
   */
  public function with(object $option): self {
    return new self([$option::class => $option] + $this->objects);
  }

  /**
   * Returns the class names of all objects.
   *
   * @return list<class-string>
   *   One class name for each object.
   *
   * @internal
   */
  public function classes(): array {
    return array_keys($this->objects);
  }

}
