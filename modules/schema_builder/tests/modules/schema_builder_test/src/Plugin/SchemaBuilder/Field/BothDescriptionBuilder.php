<?php

declare(strict_types=1);

namespace Drupal\schema_builder_test\Plugin\SchemaBuilder\Field;

use Drupal\schema_builder\Attribute\FieldSchemaBuilder;
use Drupal\schema_builder\Context\FieldContext;
use Drupal\schema_builder\Plugin\SchemaBuilder\FieldSchemaBuilderBase;
use Drupal\schema_builder\Schema\FieldNode;
use Drupal\schema_builder_test\Option\Marker;
use Drupal\schema_builder_test\Option\Other;

/**
 * Sets a description when the caller passes both a Marker and an Other.
 */
#[FieldSchemaBuilder(
  id: 'schema_builder_test_both_description',
  entity_type: 'entity_test',
  field_name: 'name',
  requires: [Marker::class, Other::class],
  weight: 60,
)]
final class BothDescriptionBuilder extends FieldSchemaBuilderBase {

  /**
   * {@inheritdoc}
   */
  #[\Override]
  public function build(FieldContext $context, FieldNode $field): ?FieldNode {
    return $field->withDescription('Both');
  }

}
