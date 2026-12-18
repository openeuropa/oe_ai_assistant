<?php

declare(strict_types=1);

namespace Drupal\schema_builder\SchemaBuilder\Property;

use Drupal\schema_builder\Attribute\PropertySchemaBuilder;
use Drupal\schema_builder\SchemaBuilder\PropertySchemaBuilderBase;
use Drupal\schema_builder\Context\PropertyContext;
use Drupal\schema_builder\Schema\PropertyNode;

/**
 * Sets the constant of a column from a fixed-value constraint.
 */
#[PropertySchemaBuilder(
  constraint: ['IdenticalTo', 'FixedValue'],
)]
final class ConstantBuilder extends PropertySchemaBuilderBase {

  /**
   * {@inheritdoc}
   */
  protected function build(PropertyContext $context, PropertyNode $property): PropertyNode {
    foreach (['IdenticalTo', 'FixedValue'] as $constraint) {
      $options = $context->getConstraint($constraint);
      if (isset($options['value'])) {
        return $property->withConst($options['value']);
      }
    }

    return $property;
  }

}
