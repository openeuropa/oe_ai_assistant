<?php

declare(strict_types=1);

namespace Drupal\schema_builder\Trace;

use Drupal\Component\Plugin\PluginInspectionInterface;
use Drupal\schema_builder\Context\FieldContext;
use Drupal\schema_builder\Context\PropertyContext;
use Drupal\schema_builder\Schema\BundleNode;
use Drupal\schema_builder\Schema\FieldNode;
use Drupal\schema_builder\Schema\ItemNode;
use Drupal\schema_builder\Schema\JsonSchemaWriter;
use Drupal\schema_builder\Schema\PropertyNode;

/**
 * Records what each builder changed in a schema.
 *
 * Pass an object of this class as an option to the schema builder.
 */
final class SchemaTrace {

  /**
   * The recorded runs.
   *
   * @var list<\Drupal\schema_builder\Trace\TraceEntry>
   */
  private array $entries = [];

  public function __construct(
    private readonly JsonSchemaWriter $writer = new JsonSchemaWriter(),
  ) {}

  /**
   * Returns the recorded runs, in the order they happened.
   *
   * @return list<\Drupal\schema_builder\Trace\TraceEntry>
   *   One entry for each run, also when the builder changed nothing.
   */
  public function getEntries(): array {
    return $this->entries;
  }

  /**
   * Records one run of a builder.
   *
   * @param \Drupal\Component\Plugin\PluginInspectionInterface $builder
   *   The builder.
   * @param \Drupal\schema_builder\Context\FieldContext $context
   *   The context of the level.
   * @param \Drupal\schema_builder\Schema\FieldNode|\Drupal\schema_builder\Schema\ItemNode|\Drupal\schema_builder\Schema\PropertyNode $before
   *   The node before the run.
   * @param \Drupal\schema_builder\Schema\FieldNode|\Drupal\schema_builder\Schema\ItemNode|\Drupal\schema_builder\Schema\PropertyNode|null $after
   *   The node after the run, or NULL when the builder removed the field.
   *
   * @internal
   */
  public function record(
    PluginInspectionInterface $builder,
    FieldContext $context,
    FieldNode|ItemNode|PropertyNode $before,
    FieldNode|ItemNode|PropertyNode|null $after,
  ): void {
    $path = match (TRUE) {
      $context instanceof PropertyContext => 'items.properties.' . $context->propertyName . '.',
      $before instanceof ItemNode => 'items.',
      default => '',
    };

    $this->entries[] = new TraceEntry(
      $builder->getPluginId(),
      $builder->getPluginDefinition()['weight'],
      $context->entityTypeId,
      $context->bundle,
      $context->fieldDefinition->getName(),
      $after === NULL || $after === $before ? [] : $this->diff($this->keywords($before), $this->keywords($after), $path),
      $after === NULL,
    );
  }

  /**
   * Returns the JSON Schema of a node, with a short form of the bundles.
   *
   * @param \Drupal\schema_builder\Schema\FieldNode|\Drupal\schema_builder\Schema\ItemNode|\Drupal\schema_builder\Schema\PropertyNode $node
   *   The node.
   *
   * @return array<string, mixed>
   *   The JSON Schema. A "oneOf" list contains only the bundle names, because
   *   the changes in a referenced bundle have their own entries.
   */
  private function keywords(FieldNode|ItemNode|PropertyNode $node): array {
    // The writer accepts only a bundle, so the node is put in one.
    $item = $node instanceof PropertyNode ? new ItemNode(['column' => $node]) : $node;
    $field = $item instanceof ItemNode ? new FieldNode($item) : $item;
    $schema = $this->writer->write(new BundleNode('', '', ['field' => $field]))['properties']['field'];

    // The writer always adds these two, so they are not a change.
    unset($schema['items']['type'], $schema['items']['additionalProperties']);
    if ($field->item->isChoice()) {
      $schema['items']['oneOf'] = array_map(
        static fn (BundleNode $choice): string => $choice->entityTypeId . ':' . $choice->bundle,
        $field->item->choices,
      );
    }

    return match (TRUE) {
      $node instanceof PropertyNode => $schema['items']['properties']['column'],
      $node instanceof ItemNode => $schema['items'],
      default => $schema,
    };
  }

  /**
   * Compares two JSON Schema arrays.
   *
   * @param array $before
   *   The array before the run.
   * @param array $after
   *   The array after the run.
   * @param string $path
   *   The path of the arrays, with a period at the end, or an empty string.
   *
   * @return array<string, array{old?: mixed, new?: mixed}>
   *   The changes, keyed by path.
   */
  private function diff(array $before, array $after, string $path): array {
    $changes = [];
    foreach ($before + $after as $key => $unused) {
      $old = array_key_exists($key, $before) ? ['old' => $before[$key]] : [];
      $new = array_key_exists($key, $after) ? ['new' => $after[$key]] : [];
      if (($old['old'] ?? NULL) === ($new['new'] ?? NULL) && count($old) === count($new)) {
        continue;
      }

      if ($this->isObject($old['old'] ?? NULL) && $this->isObject($new['new'] ?? NULL)) {
        $changes += $this->diff($before[$key], $after[$key], $path . $key . '.');
        continue;
      }
      $changes[$path . $key] = $old + $new;
    }

    return $changes;
  }

  /**
   * Checks whether a value is a JSON object, and not a list or a scalar.
   *
   * @param mixed $value
   *   The value.
   *
   * @return bool
   *   TRUE for an array with string keys. An empty array also counts.
   */
  private function isObject(mixed $value): bool {
    return is_array($value) && ($value === [] || !array_is_list($value));
  }

}
