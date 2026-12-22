<?php

declare(strict_types=1);

namespace Drupal\schema_builder\Plugin\SchemaBuilder\Property;

use Drupal\schema_builder\Attribute\PropertySchemaBuilder;
use Drupal\schema_builder\Context\PropertyContext;
use Drupal\schema_builder\Plugin\SchemaBuilder\PropertySchemaBuilderBase;
use Drupal\schema_builder\Schema\PropertyNode;

/**
 * Sets the length of a string from the Length constraint.
 */
#[PropertySchemaBuilder(
  id: 'length',
  constraint: 'Length',
)]
final class LengthBuilder extends PropertySchemaBuilderBase {

  /**
   * {@inheritdoc}
   */
  #[\Override]
  public function build(PropertyContext $context, PropertyNode $property): PropertyNode {
    $options = $context->getConstraint('Length');

    if (isset($options['min'])) {
      $property = $property->withMinLength((int) $options['min']);
    }
    if (isset($options['max'])) {
      $property = $property->withMaxLength((int) $options['max']);
    }

    return $property;
  }

}
