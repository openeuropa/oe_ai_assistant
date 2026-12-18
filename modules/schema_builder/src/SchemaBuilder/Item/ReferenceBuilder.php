<?php

declare(strict_types=1);

namespace Drupal\schema_builder\SchemaBuilder\Item;

use Drupal\schema_builder\Attribute\FieldItemSchemaBuilder;
use Drupal\schema_builder\SchemaBuilder\FieldItemSchemaBuilderBase;
use Drupal\schema_builder\Context\ItemContext;
use Drupal\schema_builder\Schema\ItemNode;
use Drupal\schema_builder\SchemaBuilderInterface;

/**
 * Replaces the columns of a reference item with the target bundles.
 */
#[FieldItemSchemaBuilder(
  field_type: 'entity_reference_revisions',
  weight: 50,
)]
final class ReferenceBuilder extends FieldItemSchemaBuilderBase {

  public function __construct(
    private readonly SchemaBuilderInterface $schemaBuilder,
  ) {}

  /**
   * {@inheritdoc}
   */
  protected function build(ItemContext $context, ItemNode $item): ItemNode {
    $storage = $context->fieldDefinition->getFieldStorageDefinition();
    $targetType = $storage->getSetting('target_type');
    $bundles = $context->fieldDefinition->getSetting('handler_settings')['target_bundles'] ?? NULL;

    // A field without target bundles accepts every bundle, which is too wide
    // to describe. The item keeps its columns.
    if ($targetType === NULL || empty($bundles)) {
      return $item;
    }

    $choices = [];
    foreach (array_keys($bundles) as $bundle) {
      // The builder returns NULL for a bundle that is already being walked.
      $choice = $this->schemaBuilder->bundle($targetType, $bundle, $context->options->all());
      if ($choice !== NULL) {
        $choices[] = $choice;
      }
    }

    return $choices === [] ? $item : $item->withChoices($choices);
  }

}
