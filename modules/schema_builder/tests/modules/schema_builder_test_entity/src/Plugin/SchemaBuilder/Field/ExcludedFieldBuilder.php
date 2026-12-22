<?php

declare(strict_types=1);

namespace Drupal\schema_builder_test_entity\Plugin\SchemaBuilder\Field;

use Drupal\schema_builder\Attribute\FieldSchemaBuilder;
use Drupal\schema_builder\Context\FieldContext;
use Drupal\schema_builder\Plugin\SchemaBuilder\FieldSchemaBuilderBase;
use Drupal\schema_builder\Schema\FieldNode;

/**
 * Removes the "excluded" field from the schema.
 */
#[FieldSchemaBuilder(
  id: 'schema_builder_test_entity_excluded_field',
  entity_type: 'schema_builder_test_entity',
  field_name: 'excluded',
  weight: 100,
)]
final class ExcludedFieldBuilder extends FieldSchemaBuilderBase {

  /**
   * {@inheritdoc}
   */
  #[\Override]
  public function build(FieldContext $context, FieldNode $field): ?FieldNode {
    return NULL;
  }

}
