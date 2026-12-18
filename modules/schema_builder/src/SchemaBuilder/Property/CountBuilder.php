<?php

declare(strict_types=1);

namespace Drupal\schema_builder\SchemaBuilder\Property;

use Drupal\schema_builder\Attribute\PropertySchemaBuilder;
use Drupal\schema_builder\SchemaBuilder\PropertySchemaBuilderBase;
use Drupal\schema_builder\Context\PropertyContext;
use Drupal\schema_builder\Schema\PropertyNode;

/**
 * Sets the number of values of a column from the Count constraint.
 */
#[PropertySchemaBuilder(
  constraint: 'Count',
)]
final class CountBuilder extends PropertySchemaBuilderBase {

  /**
   * {@inheritdoc}
   */
  protected function build(PropertyContext $context, PropertyNode $property): PropertyNode {
    $options = $context->getConstraint('Count');

    if (isset($options['min'])) {
      $property = $property->withMinItems((int) $options['min']);
    }
    if (isset($options['max'])) {
      $property = $property->withMaxItems((int) $options['max']);
    }

    return $property;
  }

}
