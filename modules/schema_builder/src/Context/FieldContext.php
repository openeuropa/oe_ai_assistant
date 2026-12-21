<?php

declare(strict_types=1);

namespace Drupal\schema_builder\Context;

use Drupal\Core\Field\FieldDefinitionInterface;

/**
 * Contains the field being described and its constraints.
 */
class FieldContext {

  /**
   * Class constructor.
   *
   * @param string $entityTypeId
   *   The entity type the field belongs to.
   * @param string $bundle
   *   The bundle the field belongs to.
   * @param \Drupal\Core\Field\FieldDefinitionInterface $fieldDefinition
   *   The field being described.
   * @param array $constraints
   *   Constraint options keyed by constraint name. They are the constraints
   *   of the level this context describes, not of the whole field.
   * @param \Drupal\schema_builder\Context\Options $options
   *   The options the caller passed to the schema builder.
   */
  public function __construct(
    public readonly string $entityTypeId,
    public readonly string $bundle,
    public readonly FieldDefinitionInterface $fieldDefinition,
    public readonly array $constraints,
    public readonly Options $options,
  ) {}

  /**
   * Returns the option object of a class, or NULL when the caller passed none.
   *
   * @param class-string<T> $class
   *   The class of the option object.
   *
   * @template T of object
   *
   * @return T|null
   *   The object, or NULL when the caller passed none of that class.
   */
  public function option(string $class): ?object {
    return $this->options->get($class);
  }

  /**
   * Returns the options of one constraint, or NULL when it is not set.
   */
  public function getConstraint(string $name): ?array {
    return $this->constraints[$name] ?? NULL;
  }

}
