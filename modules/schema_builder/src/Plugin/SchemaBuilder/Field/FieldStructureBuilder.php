<?php

declare(strict_types=1);

namespace Drupal\schema_builder\Plugin\SchemaBuilder\Field;

use Drupal\Core\Field\FieldStorageDefinitionInterface;
use Drupal\schema_builder\Attribute\FieldSchemaBuilder;
use Drupal\schema_builder\Context\FieldContext;
use Drupal\schema_builder\Plugin\SchemaBuilder\FieldSchemaBuilderBase;
use Drupal\schema_builder\Schema\FieldNode;

/**
 * Sets the minimum and maximum number of items of a field.
 */
#[FieldSchemaBuilder(
  id: 'field_structure',
  weight: -60,
)]
final class FieldStructureBuilder extends FieldSchemaBuilderBase {

  /**
   * {@inheritdoc}
   */
  #[\Override]
  public function build(FieldContext $context, FieldNode $field): ?FieldNode {
    $cardinality = $context->fieldDefinition->getFieldStorageDefinition()->getCardinality();
    if ($cardinality !== FieldStorageDefinitionInterface::CARDINALITY_UNLIMITED) {
      $field = $field->withMaxItems($cardinality);
    }

    // The "required" list of the bundle accepts an empty array, which then
    // fails the NotNull constraint of Drupal on save. A required field needs
    // at least one item.
    if ($context->fieldDefinition->isRequired()) {
      $field = $field->withMinItems(1);
    }

    return $field;
  }

}
