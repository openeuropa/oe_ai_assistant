<?php

declare(strict_types=1);

namespace Drupal\schema_builder\Plugin\SchemaBuilder\Field;

use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\schema_builder\Attribute\FieldSchemaBuilder;
use Drupal\schema_builder\Context\FieldContext;
use Drupal\schema_builder\Plugin\SchemaBuilder\FieldSchemaBuilderBase;
use Drupal\schema_builder\Schema\FieldNode;
use Drupal\schema_builder\Schema\ItemNode;
use Drupal\schema_builder\Schema\PropertyNode;

/**
 * Sets the bundle field to a constant with the bundle being described.
 */
#[FieldSchemaBuilder(
  id: 'bundle_key',
  weight: 20,
)]
final class BundleKeyBuilder extends FieldSchemaBuilderBase {

  public function __construct(
    array $configuration,
    string $plugin_id,
    array $plugin_definition,
    private readonly EntityTypeManagerInterface $entityTypeManager,
  ) {
    parent::__construct($configuration, $plugin_id, $plugin_definition);
  }

  /**
   * {@inheritdoc}
   */
  #[\Override]
  public function build(FieldContext $context, FieldNode $field): ?FieldNode {
    $bundleKey = $this->entityTypeManager
      ->getDefinition($context->entityTypeId)
      ->getKey('bundle');

    if ($bundleKey !== $context->fieldDefinition->getName()) {
      return $field;
    }

    // The column is "target_id" when the entity type has a bundle entity
    // type, and "value" when it has none.
    return $field
      ->withItem(static fn (ItemNode $item): ItemNode => $item->withMainProperty(
        static fn (PropertyNode $property): PropertyNode => $property->withConst($context->bundle),
      ))
      ->withMaxItems(1);
  }

}
