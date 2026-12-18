<?php

declare(strict_types=1);

namespace Drupal\oe_ai_assistant\SchemaBuilder;

use Drupal\schema_builder\Attribute\FieldSchemaBuilder;
use Drupal\schema_builder\SchemaBuilder\FieldSchemaBuilderBase;
use Drupal\schema_builder\Context\FieldContext;
use Drupal\schema_builder\Schema\FieldNode;
use Drupal\schema_builder\Schema\ItemNode;
use Drupal\schema_builder\Schema\PropertyNode;

/**
 * Sets the default values of the chosen template as constants on a field.
 *
 * A constant is part of the schema, so the validation checks the value.
 */
#[FieldSchemaBuilder(
  weight: 40,
)]
final class TemplateDefaultsBuilder extends FieldSchemaBuilderBase {

  /**
   * {@inheritdoc}
   */
  protected function build(FieldContext $context, FieldNode $field): ?FieldNode {
    $template = $context->parameters['template'] ?? NULL;
    if (!$template instanceof TemplateIndex) {
      return $field;
    }

    // A choice has no columns to set.
    if ($field->item->isChoice()) {
      return $field;
    }

    $default = $template->defaultFor(
      $context->entityTypeId,
      $context->bundle,
      $context->fieldDefinition->getName(),
    );
    if ($default === NULL) {
      return $field;
    }

    // A default is a list of items. Only the first item is used.
    $values = reset($default);

    return $field
      ->withItem(static function (ItemNode $item) use ($values): ItemNode {
        foreach ($values as $column => $value) {
          // An earlier rule can remove a column, for example the text format.
          // The template value is not used for a removed column.
          if (!$item->hasProperty($column)) {
            continue;
          }
          // The template value replaces a constant that an earlier rule set.
          $item = $item->withProperty(
            $column,
            static fn (PropertyNode $property): PropertyNode => $property->withoutConst()->withConst($value),
          );
        }
        return $item;
      })
      ->withMaxItems(1)
      ->withMinItems(1);
  }

}
