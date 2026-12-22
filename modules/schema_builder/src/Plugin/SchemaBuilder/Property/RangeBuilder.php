<?php

declare(strict_types=1);

namespace Drupal\schema_builder\Plugin\SchemaBuilder\Property;

use Drupal\schema_builder\Attribute\PropertySchemaBuilder;
use Drupal\schema_builder\Context\PropertyContext;
use Drupal\schema_builder\Plugin\SchemaBuilder\PropertySchemaBuilderBase;
use Drupal\schema_builder\Schema\PropertyNode;

/**
 * Sets the bounds of a number from the Range and PositiveOrZero constraints.
 */
#[PropertySchemaBuilder(
  id: 'range',
  constraint: ['Range', 'PositiveOrZero'],
)]
final class RangeBuilder extends PropertySchemaBuilderBase {

  /**
   * {@inheritdoc}
   */
  #[\Override]
  public function build(PropertyContext $context, PropertyNode $property): PropertyNode {
    // JSON Schema accepts only numbers for minimum and maximum. A bound that
    // is not numeric, such as a date, is skipped.
    $options = $context->getConstraint('Range') ?? [];
    if (is_numeric($options['min'] ?? NULL)) {
      $property = $property->withMinimum($options['min'] + 0);
    }
    if (is_numeric($options['max'] ?? NULL)) {
      $property = $property->withMaximum($options['max'] + 0);
    }

    // PositiveOrZero is the same as a Range with a minimum of 0.
    if ($context->getConstraint('PositiveOrZero') !== NULL && $property->minimum === NULL) {
      $property = $property->withMinimum(0);
    }

    return $property;
  }

}
