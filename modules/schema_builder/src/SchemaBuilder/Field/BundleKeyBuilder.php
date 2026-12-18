<?php

declare(strict_types=1);

namespace Drupal\schema_builder\SchemaBuilder\Field;

use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\schema_builder\Attribute\FieldSchemaBuilder;
use Drupal\schema_builder\SchemaBuilder\FieldSchemaBuilderBase;
use Drupal\schema_builder\Context\FieldContext;

/**
 * Pins the bundle field of an entity to the bundle being described.
 *
 * A reference that offers a choice of bundles needs each choice to name
 * itself, or a reader cannot tell which one a payload is meant to be, and
 * two bundles sharing a field would both match.
 */
#[FieldSchemaBuilder(
  weight: 20,
)]
final class BundleKeyBuilder extends FieldSchemaBuilderBase {

  public function __construct(
    private readonly EntityTypeManagerInterface $entityTypeManager,
  ) {}

  /**
   * {@inheritdoc}
   */
  protected function build(FieldContext $context, array $schema): ?array {
    $bundleKey = $this->entityTypeManager
      ->getDefinition($context->entityTypeId)
      ->getKey('bundle');

    if ($bundleKey !== $context->fieldDefinition->getName()) {
      return $schema;
    }

    // The bundle column is not always the same:
    // - "target_id" if the entity type has a bundle entity type.
    // - "value" if the entity type has no bundle entity type.
    // The main property of the field storage gives the correct column.
    $column = $context->fieldDefinition->getFieldStorageDefinition()->getMainPropertyName();
    $schema['items']['properties'][$column]['const'] = $context->bundle;
    $schema['maxItems'] = 1;

    return $schema;
  }

}
