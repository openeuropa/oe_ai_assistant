<?php

declare(strict_types=1);

namespace Drupal\schema_builder\SchemaBuilder\Property;

use Drupal\schema_builder\Attribute\PropertySchemaBuilder;
use Drupal\schema_builder\SchemaBuilder\PropertySchemaBuilderBase;
use Drupal\schema_builder\Context\PropertyContext;
use Drupal\schema_builder\Schema\PropertyNode;
use Drupal\schema_builder\Schema\Format;

/**
 * Sets the format of a string from the constraints that imply one.
 */
#[PropertySchemaBuilder(
  constraint: ['Email', 'Uuid', 'UriHost', 'DateTimeFormat'],
)]
final class StringFormatBuilder extends PropertySchemaBuilderBase {

  /**
   * The format of each constraint.
   */
  private const FORMATS = [
    'Email' => Format::Email,
    'Uuid' => Format::Uuid,
    'UriHost' => Format::Hostname,
    'DateTimeFormat' => Format::DateTime,
  ];

  /**
   * {@inheritdoc}
   */
  protected function build(PropertyContext $context, PropertyNode $property): PropertyNode {
    foreach (self::FORMATS as $constraint => $format) {
      if ($context->getConstraint($constraint) !== NULL) {
        return $property->withFormat($format);
      }
    }

    return $property;
  }

}
