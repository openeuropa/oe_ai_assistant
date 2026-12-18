<?php

declare(strict_types=1);

namespace Drupal\oe_ai_assistant\SchemaBuilder;

use Drupal\schema_builder\Attribute\FieldItemSchemaBuilder;
use Drupal\schema_builder\Context\ItemContext;
use Drupal\schema_builder\Schema\ItemNode;
use Drupal\schema_builder\SchemaBuilder\FieldItemSchemaBuilderBase;

/**
 * Removes the text format column of a formatted-text item.
 *
 * The allowed formats depend on the account. A schema that lists them cannot
 * be cached.
 */
#[FieldItemSchemaBuilder(
  requires: Drafting::class,
  weight: 10,
)]
final class TextFormatBuilder extends FieldItemSchemaBuilderBase {

  /**
   * {@inheritdoc}
   */
  protected function build(ItemContext $context, ItemNode $item): ItemNode {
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
