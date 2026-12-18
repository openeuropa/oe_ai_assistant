<?php

declare(strict_types=1);

namespace Drupal\schema_builder\Event;

use Drupal\schema_builder\Context\PropertyContext;
use Drupal\schema_builder\Schema\PropertyNode;

/**
 * Contains the node of one column for the builders to change.
 */
final class PropertySchemaEvent extends SchemaEvent {

  public function __construct(
    private readonly PropertyContext $context,
    private PropertyNode $node,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function getContext(): PropertyContext {
    return $this->context;
  }

  /**
   * Returns the node as the last builder left it.
   */
  public function getNode(): PropertyNode {
    return $this->node;
  }

  /**
   * Replaces the node.
   */
  public function setNode(PropertyNode $node): void {
    $this->node = $node;
  }

}
