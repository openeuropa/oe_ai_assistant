<?php

declare(strict_types=1);

namespace Drupal\schema_builder\Plugin\SchemaBuilder\Item;

use Drupal\schema_builder\Attribute\FieldItemSchemaBuilder;
use Drupal\schema_builder\Context\ItemContext;
use Drupal\schema_builder\Plugin\SchemaBuilder\FieldItemSchemaBuilderBase;
use Drupal\schema_builder\Schema\ItemNode;

/**
 * Removes the columns that nothing may write to.
 *
 * These are the computed, internal and serialized columns.
 */
#[FieldItemSchemaBuilder(
  id: 'internal_property',
  weight: -100,
)]
final class InternalPropertyBuilder extends FieldItemSchemaBuilderBase {

  /**
   * {@inheritdoc}
   */
  #[\Override]
  public function build(ItemContext $context, ItemNode $item): ItemNode {
    $serialized = $this->serializedColumns($context);

    foreach ($context->fieldDefinition->getItemDefinition()->getPropertyDefinitions() as $name => $property) {
      if ($property->isComputed() || $property->isInternal() || in_array($name, $serialized, TRUE)) {
        $item = $item->withoutProperty($name);
      }
    }

    return $item;
  }

  /**
   * Returns the names of the columns that the field type stores serialized.
   *
   * @param \Drupal\schema_builder\Context\ItemContext $context
   *   The context of the item.
   *
   * @return list<string>
   *   The column names.
   */
  private function serializedColumns(ItemContext $context): array {
    $storage = $context->fieldDefinition->getFieldStorageDefinition();
    $itemClass = $context->fieldDefinition->getItemDefinition()->getClass();
    $columns = $itemClass::schema($storage)['columns'] ?? [];

    return array_keys(array_filter(
      $columns,
      static fn (array $column): bool => !empty($column['serialize']),
    ));
  }

}
