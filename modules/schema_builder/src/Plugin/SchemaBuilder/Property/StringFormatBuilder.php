<?php

declare(strict_types=1);

namespace Drupal\schema_builder\Plugin\SchemaBuilder\Property;

use Drupal\schema_builder\Attribute\PropertySchemaBuilder;
use Drupal\schema_builder\Context\PropertyContext;
use Drupal\schema_builder\Plugin\SchemaBuilder\PropertySchemaBuilderBase;
use Drupal\schema_builder\Schema\Format;
use Drupal\schema_builder\Schema\PropertyNode;

/**
 * Sets the format of a string from the constraints that imply one.
 */
#[PropertySchemaBuilder(
  id: 'string_format',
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
  #[\Override]
  public function build(PropertyContext $context, PropertyNode $property): PropertyNode {
    foreach (self::FORMATS as $constraint => $format) {
      if ($context->getConstraint($constraint) !== NULL) {
        return $property->withFormat($format);
      }
    }

    return $property;
  }

}
