<?php

declare(strict_types=1);

namespace Drupal\schema_builder_test\SchemaBuilder;

use Drupal\schema_builder\Attribute\FieldSchemaBuilder;
use Drupal\schema_builder\Context\FieldContext;
use Drupal\schema_builder\Schema\FieldNode;
use Drupal\schema_builder\SchemaBuilder\FieldSchemaBuilderBase;
use Drupal\schema_builder_test\Option\Marker;
use Drupal\schema_builder_test\Option\Other;

/**
 * Sets a description when the caller passes both a Marker and an Other.
 */
#[FieldSchemaBuilder(
  entity_type: 'entity_test',
  field_name: 'name',
  requires: [Marker::class, Other::class],
  weight: 60,
)]
final class BothDescriptionBuilder extends FieldSchemaBuilderBase {

  /**
   * {@inheritdoc}
   */
  protected function build(FieldContext $context, FieldNode $field): ?FieldNode {
    return $field->withDescription('Both');
  }

}
