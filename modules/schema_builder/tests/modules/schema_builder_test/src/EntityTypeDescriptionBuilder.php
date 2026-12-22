<?php

declare(strict_types=1);

namespace Drupal\schema_builder_test;

use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\schema_builder\Context\FieldContext;
use Drupal\schema_builder\Plugin\SchemaBuilder\FieldSchemaBuilderBase;
use Drupal\schema_builder\Schema\FieldNode;

/**
 * Sets the description of a field to the label of its entity type.
 *
 * The class has no attribute, so it runs only when a hook adds it.
 */
final class EntityTypeDescriptionBuilder extends FieldSchemaBuilderBase {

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
    return $field->withDescription((string) $this->entityTypeManager->getDefinition($context->entityTypeId)->getLabel());
  }

}
