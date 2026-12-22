<?php

declare(strict_types=1);

namespace Drupal\oe_ai_assistant\Plugin\SchemaBuilder\Field;

use Drupal\oe_ai_assistant\SchemaBuilder\Drafting;
use Drupal\oe_ai_assistant\SchemaBuilder\TemplateIndex;
use Drupal\schema_builder\Attribute\FieldSchemaBuilder;
use Drupal\schema_builder\Context\FieldContext;
use Drupal\schema_builder\Plugin\SchemaBuilder\FieldSchemaBuilderBase;
use Drupal\schema_builder\Schema\FieldNode;
use Drupal\schema_builder\Schema\ItemNode;
use Drupal\schema_builder\Schema\PropertyNode;

/**
 * Sets the default values of the chosen template as constants on a field.
 *
 * A constant is part of the schema, so the validation checks the value.
 */
#[FieldSchemaBuilder(
  id: 'oe_ai_assistant_template_defaults',
  requires: [Drafting::class, TemplateIndex::class],
  weight: 40,
)]
final class TemplateDefaultsBuilder extends FieldSchemaBuilderBase {

  /**
   * {@inheritdoc}
   */
  #[\Override]
  public function build(FieldContext $context, FieldNode $field): ?FieldNode {
    $template = $context->option(TemplateIndex::class);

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
          // An earlier rule can remove the "format" column of a text field.
          // The template gives no value to a removed column.
          if (!$item->hasProperty($column)) {
            continue;
          }
          // The value replaces a constant that an earlier rule set.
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
