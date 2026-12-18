<?php

declare(strict_types=1);

namespace Drupal\oe_ai_assistant\SchemaBuilder;

use Drupal\schema_builder\Attribute\FieldItemSchemaBuilder;
use Drupal\schema_builder\SchemaBuilder\FieldItemSchemaBuilderBase;
use Drupal\schema_builder\Context\ItemContext;
use Drupal\schema_builder\Schema\BundleNode;
use Drupal\schema_builder\Schema\ItemNode;

/**
 * Removes the bundles of a reference that the chosen template does not name.
 */
#[FieldItemSchemaBuilder(
  field_type: 'entity_reference_revisions',
  weight: 60,
)]
final class TemplateBundlesBuilder extends FieldItemSchemaBuilderBase {

  /**
   * {@inheritdoc}
   */
  protected function build(ItemContext $context, ItemNode $item): ItemNode {
    $template = $context->parameters['template'] ?? NULL;
    if (!$template instanceof TemplateIndex || !$item->isChoice()) {
      return $item;
    }

    $kept = array_values(array_filter(
      $item->choices,
      static fn (BundleNode $choice): bool => $template->covers($choice->entityTypeId, $choice->bundle),
    ));

    // A template that names none of the bundles keeps all of them.
    return $kept === [] ? $item : $item->withChoices($kept);
  }

}
