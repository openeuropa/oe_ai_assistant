<?php

declare(strict_types=1);

namespace Drupal\schema_builder\Plugin\SchemaBuilder\Property;

use Drupal\schema_builder\Attribute\PropertySchemaBuilder;
use Drupal\schema_builder\Context\PropertyContext;
use Drupal\schema_builder\Plugin\SchemaBuilder\PropertySchemaBuilderBase;
use Drupal\schema_builder\Schema\Format;
use Drupal\schema_builder\Schema\PropertyNode;

/**
 * Sets the allowed values and the format of the main column.
 */
#[PropertySchemaBuilder(
  id: 'field_settings',
  weight: 10,
)]
final class FieldSettingsBuilder extends PropertySchemaBuilderBase {

  /**
   * {@inheritdoc}
   */
  #[\Override]
  public function build(PropertyContext $context, PropertyNode $property): PropertyNode {
    $storage = $context->fieldDefinition->getFieldStorageDefinition();

    // The settings describe the value of the field, which is in the main
    // column. Its name is not always "value".
    if ($context->propertyName !== $storage->getMainPropertyName()) {
      return $property;
    }

    $settings = $storage->getSettings() + $context->fieldDefinition->getSettings();

    // With allowed_values_function, the field computes its options at run
    // time and allowed_values is out of date.
    if (!empty($settings['allowed_values']) && empty($settings['allowed_values_function'])) {
      $property = $property->withEnum(array_keys($settings['allowed_values']));
    }

    if (($settings['datetime_type'] ?? NULL) !== NULL) {
      $property = $property->withFormat($settings['datetime_type'] === 'date' ? Format::Date : Format::DateTime);
    }

    return $property;
  }

}
