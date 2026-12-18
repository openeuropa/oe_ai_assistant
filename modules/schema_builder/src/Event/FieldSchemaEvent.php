<?php

declare(strict_types=1);

namespace Drupal\schema_builder\Event;

use Drupal\schema_builder\Context\FieldContext;
use Drupal\schema_builder\Schema\FieldNode;

/**
 * Contains the node of one field for the builders to change.
 */
final class FieldSchemaEvent extends SchemaEvent {

  /**
   * Whether a builder removed the field.
   */
  private bool $skipped = FALSE;

  public function __construct(
    private readonly FieldContext $context,
    private FieldNode $node,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function getContext(): FieldContext {
    return $this->context;
  }

  /**
   * Returns the node as the last builder left it.
   */
  public function getNode(): FieldNode {
    return $this->node;
  }

  /**
   * Replaces the node.
   */
  public function setNode(FieldNode $node): void {
    $this->node = $node;
  }

  /**
   * Removes the field from the bundle.
   */
  public function skip(): void {
    $this->skipped = TRUE;
  }

  /**
   * Checks if a builder removed the field.
   */
  public function isSkipped(): bool {
    return $this->skipped;
  }

}
