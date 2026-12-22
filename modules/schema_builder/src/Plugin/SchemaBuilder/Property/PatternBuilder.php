<?php

declare(strict_types=1);

namespace Drupal\schema_builder\Plugin\SchemaBuilder\Property;

use Drupal\schema_builder\Attribute\PropertySchemaBuilder;
use Drupal\schema_builder\Context\PropertyContext;
use Drupal\schema_builder\Plugin\SchemaBuilder\PropertySchemaBuilderBase;
use Drupal\schema_builder\Schema\PropertyNode;

/**
 * Sets the pattern of a column from the Regex constraint.
 */
#[PropertySchemaBuilder(
  id: 'pattern',
  constraint: 'Regex',
)]
final class PatternBuilder extends PropertySchemaBuilderBase {

  /**
   * {@inheritdoc}
   */
  #[\Override]
  public function build(PropertyContext $context, PropertyNode $property): PropertyNode {
    $options = $context->getConstraint('Regex');

    // A PHP pattern has delimiters and may have modifiers after the closing
    // delimiter. A JSON Schema pattern has neither.
    $pattern = (string) $options['pattern'];
    $delimiter = $pattern[0];
    $closing = strrpos($pattern, $delimiter);
    $pattern = $closing > 0 ? substr($pattern, 1, $closing - 1) : $pattern;

    // A Regex with "match" set to FALSE rejects the values that match.
    return ($options['match'] ?? TRUE)
      ? $property->withPattern($pattern)
      : $property->withNotPattern($pattern);
  }

}
