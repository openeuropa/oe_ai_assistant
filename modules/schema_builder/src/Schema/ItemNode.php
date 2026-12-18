<?php

declare(strict_types=1);

namespace Drupal\schema_builder\Schema;

/**
 * Describes one item of a field.
 *
 * An item is an object with columns, or a choice between bundles.
 */
final readonly class ItemNode {

  /**
   * Class constructor.
   *
   * @param array<string, \Drupal\schema_builder\Schema\PropertyNode> $properties
   *   The columns, keyed by column name.
   * @param list<string> $required
   *   The names of the required columns.
   * @param string|null $mainProperty
   *   The name of the main column, or NULL when the field has none.
   * @param list<\Drupal\schema_builder\Schema\BundleNode>|null $choices
   *   The bundles to choose from. NULL means the item is not a choice.
   */
  public function __construct(
    public array $properties = [],
    public array $required = [],
    public ?string $mainProperty = NULL,
    public ?array $choices = NULL,
  ) {}

  /**
   * Returns a copy of the item with one column changed by the callback.
   *
   * @throws \Drupal\schema_builder\Schema\SchemaConflictException
   *   Thrown when the column does not exist.
   */
  public function withProperty(string $name, callable $change): self {
    if (!$this->hasProperty($name)) {
      throw new SchemaConflictException(sprintf('The column "%s" does not exist.', $name));
    }
    $properties = $this->properties;
    $properties[$name] = $change($properties[$name]);
    return new self($properties, $this->required, $this->mainProperty, $this->choices);
  }

  /**
   * Returns a copy of the item with the main column changed by the callback.
   *
   * @throws \Drupal\schema_builder\Schema\SchemaConflictException
   *   Thrown when the item has no main column.
   */
  public function withMainProperty(callable $change): self {
    if ($this->mainProperty === NULL) {
      throw new SchemaConflictException('The item has no main column.');
    }
    return $this->withProperty($this->mainProperty, $change);
  }

  /**
   * Checks if a column exists.
   */
  public function hasProperty(string $name): bool {
    return isset($this->properties[$name]);
  }

  /**
   * Removes a column. Also removes it from the required columns.
   *
   * @throws \Drupal\schema_builder\Schema\SchemaConflictException
   *   Thrown when the column does not exist.
   */
  public function withoutProperty(string $name): self {
    if (!$this->hasProperty($name)) {
      throw new SchemaConflictException(sprintf('The column "%s" does not exist.', $name));
    }
    $properties = $this->properties;
    unset($properties[$name]);
    $required = array_values(array_diff($this->required, [$name]));
    return new self($properties, $required, $this->mainProperty, $this->choices);
  }

  /**
   * Adds a column to the required columns.
   *
   * @throws \Drupal\schema_builder\Schema\SchemaConflictException
   *   Thrown when the column does not exist.
   */
  public function withRequired(string $name): self {
    if (!$this->hasProperty($name)) {
      throw new SchemaConflictException(sprintf('The column "%s" does not exist.', $name));
    }
    $required = $this->required;
    if (!in_array($name, $required, TRUE)) {
      $required[] = $name;
    }
    return new self($this->properties, $required, $this->mainProperty, $this->choices);
  }

  /**
   * Makes the item a choice between bundles. Removes the columns.
   */
  public function withChoices(array $choices): self {
    return new self([], [], NULL, array_values($choices));
  }

  /**
   * Checks if the item is a choice between bundles.
   */
  public function isChoice(): bool {
    return $this->choices !== NULL;
  }

}
