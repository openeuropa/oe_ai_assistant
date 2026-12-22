<?php

declare(strict_types=1);

namespace Drupal\schema_builder\Plugin\SchemaBuilder;

use Drupal\Component\Plugin\PluginInspectionInterface;
use Drupal\schema_builder\Context\ItemContext;
use Drupal\schema_builder\Schema\ItemNode;

/**
 * Interface for a plugin that changes a field item.
 */
interface FieldItemSchemaBuilderInterface extends PluginInspectionInterface {

  /**
   * Returns the changed field item.
   *
   * @param \Drupal\schema_builder\Context\ItemContext $context
   *   The context of the field item.
   * @param \Drupal\schema_builder\Schema\ItemNode $item
   *   The field item with the changes of the builders that already ran.
   *
   * @return \Drupal\schema_builder\Schema\ItemNode
   *   The changed field item.
   *
   * @throws \Drupal\schema_builder\Schema\SchemaConflictException
   *   Thrown when a change conflicts with a value that is already set, or
   *   names a column that does not exist.
   */
  public function build(ItemContext $context, ItemNode $item): ItemNode;

}
