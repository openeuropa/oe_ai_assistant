<?php

declare(strict_types=1);

namespace Drupal\schema_builder_test\SchemaBuilder;

use Drupal\schema_builder\Attribute\FieldSchemaBuilder;
use Drupal\schema_builder\Context\FieldContext;
use Drupal\schema_builder\Schema\FieldNode;
use Drupal\schema_builder\SchemaBuilder\FieldSchemaBuilderBase;
use Drupal\schema_builder_test\Option\Other;

/**
 * Sets a description that depends on the optional Other option.
 */
#[FieldSchemaBuilder(
  entity_type: 'entity_test',
  field_name: 'name',
  uses: Other::class,
  weight: 10,
)]
final class UsesDescriptionBuilder extends FieldSchemaBuilderBase {

  /**
   * {@inheritdoc}
   */
  protected function build(FieldContext $context, FieldNode $field): ?FieldNode {
    return $field->withDescription($context->option(Other::class) === NULL ? 'Plain' : 'Other');
  }

}
