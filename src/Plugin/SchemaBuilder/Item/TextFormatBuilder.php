<?php

declare(strict_types=1);

namespace Drupal\oe_ai_assistant\Plugin\SchemaBuilder\Item;

use Drupal\oe_ai_assistant\SchemaBuilder\Drafting;
use Drupal\schema_builder\Attribute\FieldItemSchemaBuilder;
use Drupal\schema_builder\Context\ItemContext;
use Drupal\schema_builder\Plugin\SchemaBuilder\FieldItemSchemaBuilderBase;
use Drupal\schema_builder\Schema\ItemNode;

/**
 * Removes the text format column of a formatted-text item.
 *
 * The allowed formats depend on the account. A schema that lists them cannot
 * be cached.
 */
#[FieldItemSchemaBuilder(
  id: 'oe_ai_assistant_text_format',
  requires: Drafting::class,
  weight: 10,
)]
final class TextFormatBuilder extends FieldItemSchemaBuilderBase {

  /**
   * {@inheritdoc}
   */
  #[\Override]
  public function build(ItemContext $context, ItemNode $item): ItemNode {
    foreach ($context->fieldDefinition->getItemDefinition()->getPropertyDefinitions() as $name => $property) {
      // The data type matches every field type that stores formatted text.
      if ($property->getDataType() !== 'filter_format') {
        continue;
      }

      $item = $item->withoutProperty($name);
    }

    return $item;
  }

}
