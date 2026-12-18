<?php

declare(strict_types=1);

namespace Drupal\schema_builder\Schema;

/**
 * Describes one field: a list of items.
 */
final readonly class FieldNode {

  public function __construct(
    public ItemNode $item,
    public ?int $minItems = NULL,
    public ?int $maxItems = NULL,
    public ?string $description = NULL,
  ) {}

  /**
   * Returns a copy of the field with the item changed by the callback.
   */
  public function withItem(callable $change): self {
    return new self($change($this->item), $this->minItems, $this->maxItems, $this->description);
  }

  /**
   * Keeps the larger minimum item count.
   */
  public function withMinItems(int $minItems): self {
    return new self($this->item, max($this->minItems ?? $minItems, $minItems), $this->maxItems, $this->description);
  }

  /**
   * Keeps the smaller maximum item count.
   */
  public function withMaxItems(int $maxItems): self {
    return new self($this->item, $this->minItems, min($this->maxItems ?? $maxItems, $maxItems), $this->description);
  }

  /**
   * Sets the description.
   */
  public function withDescription(string $description): self {
    return new self($this->item, $this->minItems, $this->maxItems, $description);
  }

}
