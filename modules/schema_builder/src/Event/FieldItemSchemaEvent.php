<?php

declare(strict_types=1);

namespace Drupal\schema_builder\Event;

use Drupal\schema_builder\Context\ItemContext;
use Drupal\schema_builder\Schema\ItemNode;

/**
 * Contains the node of one field item for the builders to change.
 */
final class FieldItemSchemaEvent extends SchemaEvent {

  public function __construct(
    private readonly ItemContext $context,
    private ItemNode $node,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function getContext(): ItemContext {
    return $this->context;
  }

  /**
   * Returns the node as the last builder left it.
   */
  public function getNode(): ItemNode {
    return $this->node;
  }

  /**
   * Replaces the node.
   */
  public function setNode(ItemNode $node): void {
    $this->node = $node;
  }

}
