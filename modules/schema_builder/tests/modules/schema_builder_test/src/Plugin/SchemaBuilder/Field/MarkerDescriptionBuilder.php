<?php

declare(strict_types=1);

namespace Drupal\schema_builder_test\Plugin\SchemaBuilder\Field;

use Drupal\schema_builder\Attribute\FieldSchemaBuilder;
use Drupal\schema_builder\Context\FieldContext;
use Drupal\schema_builder\Plugin\SchemaBuilder\FieldSchemaBuilderBase;
use Drupal\schema_builder\Schema\FieldNode;
use Drupal\schema_builder_test\Option\Marker;

/**
 * Sets a description when the caller passes a Marker.
 */
#[FieldSchemaBuilder(
  id: 'schema_builder_test_marker_description',
  entity_type: 'entity_test',
  field_name: 'name',
  requires: Marker::class,
  weight: 50,
)]
final class MarkerDescriptionBuilder extends FieldSchemaBuilderBase {

  /**
   * {@inheritdoc}
   */
  #[\Override]
  public function build(FieldContext $context, FieldNode $field): ?FieldNode {
    return $field->withDescription('Marked');
  }

}
