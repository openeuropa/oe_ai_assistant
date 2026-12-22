<?php

declare(strict_types=1);

namespace Drupal\schema_builder\Schema;

/**
 * Describes one column of a field item.
 */
final readonly class PropertyNode {

  public function __construct(
    public ?JsonType $type = NULL,
    // NULL and FALSE are valid constants, so $hasConst tells if $const is set.
    public mixed $const = NULL,
    public bool $hasConst = FALSE,
    public ?array $enum = NULL,
    public ?int $minLength = NULL,
    public ?int $maxLength = NULL,
    public int|float|null $minimum = NULL,
    public int|float|null $maximum = NULL,
    public ?string $pattern = NULL,
    public ?string $notPattern = NULL,
    public ?Format $format = NULL,
    public ?int $minItems = NULL,
    public ?int $maxItems = NULL,
  ) {}

  /**
   * Sets the type.
   *
   * @throws \Drupal\schema_builder\Schema\SchemaConflictException
   *   Thrown when the column has another type.
   */
  public function withType(JsonType $type): self {
    if ($this->type !== NULL && $this->type !== $type) {
      throw new SchemaConflictException(sprintf('Conflict on "type": "%s" is set, "%s" is requested.', $this->type->value, $type->value));
    }
    return $this->with(['type' => $type]);
  }

  /**
   * Sets the constant value.
   *
   * @throws \Drupal\schema_builder\Schema\SchemaConflictException
   *   Thrown when the column has another constant.
   */
  public function withConst(mixed $const): self {
    if ($this->hasConst && $this->const !== $const) {
      throw new SchemaConflictException(sprintf('Conflict on "const": %s is set, %s is requested.', json_encode($this->const), json_encode($const)));
    }
    return $this->with(['const' => $const, 'hasConst' => TRUE]);
  }

  /**
   * Removes the constant value.
   */
  public function withoutConst(): self {
    return $this->with(['const' => NULL, 'hasConst' => FALSE]);
  }

  /**
   * Sets the allowed values, or keeps the values that are in both lists.
   */
  public function withEnum(array $enum): self {
    if ($this->enum !== NULL) {
      $enum = array_values(array_filter($this->enum, static fn (mixed $value): bool => in_array($value, $enum, TRUE)));
    }
    return $this->with(['enum' => array_values($enum)]);
  }

  /**
   * Keeps the larger minimum length.
   */
  public function withMinLength(int $minLength): self {
    return $this->with(['minLength' => max($this->minLength ?? $minLength, $minLength)]);
  }

  /**
   * Keeps the smaller maximum length.
   */
  public function withMaxLength(int $maxLength): self {
    return $this->with(['maxLength' => min($this->maxLength ?? $maxLength, $maxLength)]);
  }

  /**
   * Keeps the larger minimum.
   */
  public function withMinimum(int|float $minimum): self {
    return $this->with(['minimum' => max($this->minimum ?? $minimum, $minimum)]);
  }

  /**
   * Keeps the smaller maximum.
   */
  public function withMaximum(int|float $maximum): self {
    return $this->with(['maximum' => min($this->maximum ?? $maximum, $maximum)]);
  }

  /**
   * Sets the pattern.
   *
   * @throws \Drupal\schema_builder\Schema\SchemaConflictException
   *   Thrown when the column has another pattern.
   */
  public function withPattern(string $pattern): self {
    if ($this->pattern !== NULL && $this->pattern !== $pattern) {
      throw new SchemaConflictException(sprintf('Conflict on "pattern": "%s" is set, "%s" is requested.', $this->pattern, $pattern));
    }
    return $this->with(['pattern' => $pattern]);
  }

  /**
   * Sets the pattern that a value must not match.
   *
   * @throws \Drupal\schema_builder\Schema\SchemaConflictException
   *   Thrown when the column has another excluded pattern.
   */
  public function withNotPattern(string $notPattern): self {
    if ($this->notPattern !== NULL && $this->notPattern !== $notPattern) {
      throw new SchemaConflictException(sprintf('Conflict on "notPattern": "%s" is set, "%s" is requested.', $this->notPattern, $notPattern));
    }
    return $this->with(['notPattern' => $notPattern]);
  }

  /**
   * Sets the format.
   *
   * @throws \Drupal\schema_builder\Schema\SchemaConflictException
   *   Thrown when the column has another format.
   */
  public function withFormat(Format $format): self {
    if ($this->format !== NULL && $this->format !== $format) {
      throw new SchemaConflictException(sprintf('Conflict on "format": "%s" is set, "%s" is requested.', $this->format->value, $format->value));
    }
    return $this->with(['format' => $format]);
  }

  /**
   * Keeps the larger minimum item count.
   */
  public function withMinItems(int $minItems): self {
    return $this->with(['minItems' => max($this->minItems ?? $minItems, $minItems)]);
  }

  /**
   * Keeps the smaller maximum item count.
   */
  public function withMaxItems(int $maxItems): self {
    return $this->with(['maxItems' => min($this->maxItems ?? $maxItems, $maxItems)]);
  }

  /**
   * Returns a copy of the node with some values replaced.
   */
  private function with(array $changes): self {
    return new self(...array_merge(get_object_vars($this), $changes));
  }

}
