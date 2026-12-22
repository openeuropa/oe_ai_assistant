<?php

declare(strict_types=1);

namespace Drupal\schema_builder\Plugin\SchemaBuilder\Item;

use Drupal\schema_builder\Attribute\FieldItemSchemaBuilder;
use Drupal\schema_builder\Context\ItemContext;
use Drupal\schema_builder\Plugin\SchemaBuilder\FieldItemSchemaBuilderBase;
use Drupal\schema_builder\Schema\ItemNode;

/**
 * Marks the required columns of a field item.
 */
#[FieldItemSchemaBuilder(
  id: 'item_structure',
  weight: -60,
)]
final class ItemStructureBuilder extends FieldItemSchemaBuilderBase {

  /**
   * {@inheritdoc}
   */
  #[\Override]
  public function build(ItemContext $context, ItemNode $item): ItemNode {
    foreach ($context->fieldDefinition->getItemDefinition()->getPropertyDefinitions() as $name => $property) {
      // Another builder may have removed the column.
      if ($property->isRequired() && $item->hasProperty($name)) {
        $item = $item->withRequired($name);
      }
    }

    return $item;
  }

}
