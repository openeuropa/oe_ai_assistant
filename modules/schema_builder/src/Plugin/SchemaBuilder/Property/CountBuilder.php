<?php

declare(strict_types=1);

namespace Drupal\schema_builder\Plugin\SchemaBuilder\Property;

use Drupal\schema_builder\Attribute\PropertySchemaBuilder;
use Drupal\schema_builder\Context\PropertyContext;
use Drupal\schema_builder\Plugin\SchemaBuilder\PropertySchemaBuilderBase;
use Drupal\schema_builder\Schema\PropertyNode;

/**
 * Sets the number of values of a column from the Count constraint.
 */
#[PropertySchemaBuilder(
  id: 'count',
  constraint: 'Count',
)]
final class CountBuilder extends PropertySchemaBuilderBase {

  /**
   * {@inheritdoc}
   */
  #[\Override]
  public function build(PropertyContext $context, PropertyNode $property): PropertyNode {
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
