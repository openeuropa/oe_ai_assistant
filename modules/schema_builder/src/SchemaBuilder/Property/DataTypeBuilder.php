<?php

declare(strict_types=1);

namespace Drupal\schema_builder\SchemaBuilder\Property;

use Drupal\schema_builder\Attribute\PropertySchemaBuilder;
use Drupal\schema_builder\SchemaBuilder\PropertySchemaBuilderBase;
use Drupal\schema_builder\Context\PropertyContext;
use Drupal\schema_builder\Schema\PropertyNode;
use Drupal\schema_builder\Schema\JsonType;

/**
 * Sets the JSON type of a column from its typed-data type.
 */
#[PropertySchemaBuilder(
  weight: -10,
)]
final class DataTypeBuilder extends PropertySchemaBuilderBase {

  /**
   * {@inheritdoc}
   */
  protected function build(PropertyContext $context, PropertyNode $property): PropertyNode {
    // Every other type, such as a date or a URI, is a string.
    return $property->withType(match ($context->propertyDefinition->getDataType()) {
      'boolean' => JsonType::Boolean,
      'integer', 'timestamp' => JsonType::Integer,
      'float', 'decimal' => JsonType::Number,
      default => JsonType::String,
    });
  }

}
