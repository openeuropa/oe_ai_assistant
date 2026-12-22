<?php

declare(strict_types=1);

namespace Drupal\schema_builder\Plugin\SchemaBuilder\Property;

use Drupal\schema_builder\Attribute\PropertySchemaBuilder;
use Drupal\schema_builder\Context\PropertyContext;
use Drupal\schema_builder\Plugin\SchemaBuilder\PropertySchemaBuilderBase;
use Drupal\schema_builder\Schema\PropertyNode;

/**
 * Sets the allowed values of a column from the Choice constraint.
 */
#[PropertySchemaBuilder(
  id: 'choice',
  constraint: ['Choice', 'AllowedValues'],
)]
final class ChoiceBuilder extends PropertySchemaBuilderBase {

  /**
   * {@inheritdoc}
   */
  #[\Override]
  public function build(PropertyContext $context, PropertyNode $property): PropertyNode {
    // AllowedValues is the Choice subclass of list fields.
    $options = $context->getConstraint('Choice') ?? $context->getConstraint('AllowedValues');

    // AllowedValues has no choices when the list is computed at run time.
    if (!empty($options['choices'])) {
      $property = $property->withEnum(array_values($options['choices']));
    }

    // With "multiple", the bounds count the values of the column.
    if (!empty($options['multiple'])) {
      if (isset($options['min'])) {
        $property = $property->withMinItems((int) $options['min']);
      }
      if (isset($options['max'])) {
        $property = $property->withMaxItems((int) $options['max']);
      }
    }

    return $property;
  }

}
