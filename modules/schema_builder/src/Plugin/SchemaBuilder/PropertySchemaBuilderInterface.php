<?php

declare(strict_types=1);

namespace Drupal\schema_builder\Plugin\SchemaBuilder;

use Drupal\Component\Plugin\PluginInspectionInterface;
use Drupal\schema_builder\Context\PropertyContext;
use Drupal\schema_builder\Schema\PropertyNode;

/**
 * Interface for a plugin that changes a column.
 */
interface PropertySchemaBuilderInterface extends PluginInspectionInterface {

  /**
   * Returns the changed column.
   *
   * @param \Drupal\schema_builder\Context\PropertyContext $context
   *   The context of the column.
   * @param \Drupal\schema_builder\Schema\PropertyNode $property
   *   The column with the changes of the builders that already ran.
   *
   * @return \Drupal\schema_builder\Schema\PropertyNode
   *   The changed column.
   *
   * @throws \Drupal\schema_builder\Schema\SchemaConflictException
   *   Thrown when a change conflicts with a value that is already set, or
   *   names a column that does not exist.
   */
  public function build(PropertyContext $context, PropertyNode $property): PropertyNode;

}
