<?php

declare(strict_types=1);

namespace Drupal\schema_builder\Schema;

/**
 * Writes a bundle node as a JSON Schema array.
 */
final class JsonSchemaWriter {

  /**
   * Writes a bundle.
   *
   * @return array<string, mixed>
   *   The JSON Schema array.
   */
  public function write(BundleNode $bundle): array {
    $schema = [
      'type' => 'object',
      'properties' => array_map($this->writeField(...), $bundle->fields),
      'additionalProperties' => FALSE,
    ];
    if ($bundle->required !== []) {
      $schema['required'] = $bundle->required;
    }
    return $schema;
  }

  /**
   * Writes a field.
   */
  private function writeField(FieldNode $field): array {
    $schema = [
      'type' => 'array',
      'items' => $this->writeItem($field->item),
    ];
    if ($field->minItems !== NULL) {
      $schema['minItems'] = $field->minItems;
    }
    if ($field->maxItems !== NULL) {
      $schema['maxItems'] = $field->maxItems;
    }
    if ($field->description !== NULL) {
      $schema['description'] = $field->description;
    }
    return $schema;
  }

  /**
   * Writes an item.
   */
  private function writeItem(ItemNode $item): array {
    if ($item->isChoice()) {
      return [
        'type' => 'object',
        'oneOf' => array_map($this->write(...), $item->choices),
      ];
    }
    $schema = [
      'type' => 'object',
      'properties' => array_map($this->writeProperty(...), $item->properties),
      'additionalProperties' => FALSE,
    ];
    if ($item->required !== []) {
      $schema['required'] = $item->required;
    }
    return $schema;
  }

  /**
   * Writes a column. Writes only the keywords that are set.
   */
  private function writeProperty(PropertyNode $property): array {
    $schema = [];
    if ($property->type !== NULL) {
      $schema['type'] = $property->type->value;
    }
    if ($property->hasConst) {
      $schema['const'] = $property->const;
    }
    $keywords = [
      'enum' => $property->enum,
      'minLength' => $property->minLength,
      'maxLength' => $property->maxLength,
      'minimum' => $property->minimum,
      'maximum' => $property->maximum,
      'pattern' => $property->pattern,
      'format' => $property->format?->value,
      'minItems' => $property->minItems,
      'maxItems' => $property->maxItems,
    ];
    $schema += array_filter($keywords, static fn (mixed $value): bool => $value !== NULL);
    if ($property->notPattern !== NULL) {
      $schema['not'] = ['pattern' => $property->notPattern];
    }
    return $schema;
  }

}
