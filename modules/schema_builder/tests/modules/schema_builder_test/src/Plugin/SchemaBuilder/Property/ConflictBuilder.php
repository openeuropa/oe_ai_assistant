<?php

declare(strict_types=1);

namespace Drupal\schema_builder_test\Plugin\SchemaBuilder\Property;

use Drupal\schema_builder\Attribute\PropertySchemaBuilder;
use Drupal\schema_builder\Context\PropertyContext;
use Drupal\schema_builder\Plugin\SchemaBuilder\PropertySchemaBuilderBase;
use Drupal\schema_builder\Schema\JsonType;
use Drupal\schema_builder\Schema\PropertyNode;
use Drupal\schema_builder_test\Option\Conflict;

/**
 * Sets a type that conflicts with the type of the "name" field.
 */
#[PropertySchemaBuilder(
  id: 'schema_builder_test_conflict',
  entity_type: 'entity_test',
  bundle: 'alpha',
  field_name: 'name',
  requires: Conflict::class,
)]
final class ConflictBuilder extends PropertySchemaBuilderBase {

  /**
   * {@inheritdoc}
   */
  #[\Override]
  public function build(PropertyContext $context, PropertyNode $property): PropertyNode {
    return $property->withType(JsonType::Boolean);
  }

}
