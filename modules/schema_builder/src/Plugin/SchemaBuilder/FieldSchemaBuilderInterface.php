<?php

declare(strict_types=1);

namespace Drupal\schema_builder\Plugin\SchemaBuilder;

use Drupal\Component\Plugin\PluginInspectionInterface;
use Drupal\schema_builder\Context\FieldContext;
use Drupal\schema_builder\Schema\FieldNode;

/**
 * Interface for a plugin that changes a field.
 */
interface FieldSchemaBuilderInterface extends PluginInspectionInterface {

  /**
   * Returns the changed field.
   *
   * @param \Drupal\schema_builder\Context\FieldContext $context
   *   The context of the field.
   * @param \Drupal\schema_builder\Schema\FieldNode $field
   *   The field with the changes of the builders that already ran.
   *
   * @return \Drupal\schema_builder\Schema\FieldNode|null
   *   The changed field, or NULL to remove the field from the bundle.
   *
   * @throws \Drupal\schema_builder\Schema\SchemaConflictException
   *   Thrown when a change conflicts with a value that is already set, or
   *   names a column that does not exist.
   */
  public function build(FieldContext $context, FieldNode $field): ?FieldNode;

}
