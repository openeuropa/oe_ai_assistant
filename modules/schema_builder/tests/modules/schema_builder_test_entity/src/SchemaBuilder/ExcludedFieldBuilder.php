<?php

declare(strict_types=1);

namespace Drupal\schema_builder_test_entity\SchemaBuilder;

use Drupal\schema_builder\Attribute\FieldSchemaBuilder;
use Drupal\schema_builder\Context\FieldContext;
use Drupal\schema_builder\Schema\FieldNode;
use Drupal\schema_builder\SchemaBuilder\FieldSchemaBuilderBase;

/**
 * Removes the "excluded" field from the schema.
 */
#[FieldSchemaBuilder(
  entity_type: 'schema_builder_test_entity',
  field_name: 'excluded',
  weight: 100,
)]
final class ExcludedFieldBuilder extends FieldSchemaBuilderBase {

  /**
   * {@inheritdoc}
   */
  protected function build(FieldContext $context, FieldNode $field): ?FieldNode {
    return NULL;
  }

}
