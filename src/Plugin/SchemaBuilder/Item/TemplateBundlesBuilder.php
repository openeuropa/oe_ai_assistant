<?php

declare(strict_types=1);

namespace Drupal\oe_ai_assistant\Plugin\SchemaBuilder\Item;

use Drupal\oe_ai_assistant\SchemaBuilder\Drafting;
use Drupal\oe_ai_assistant\SchemaBuilder\TemplateIndex;
use Drupal\schema_builder\Attribute\FieldItemSchemaBuilder;
use Drupal\schema_builder\Context\ItemContext;
use Drupal\schema_builder\Plugin\SchemaBuilder\FieldItemSchemaBuilderBase;
use Drupal\schema_builder\Schema\BundleNode;
use Drupal\schema_builder\Schema\ItemNode;

/**
 * Removes the bundles of a reference that the chosen template does not name.
 */
#[FieldItemSchemaBuilder(
  id: 'oe_ai_assistant_template_bundles',
  requires: [Drafting::class, TemplateIndex::class],
  field_type: 'entity_reference_revisions',
  weight: 60,
)]
final class TemplateBundlesBuilder extends FieldItemSchemaBuilderBase {

  /**
   * {@inheritdoc}
   */
  #[\Override]
  public function build(ItemContext $context, ItemNode $item): ItemNode {
    $template = $context->option(TemplateIndex::class);
    if (!$item->isChoice()) {
      return $item;
    }

    $kept = array_values(array_filter(
      $item->choices,
      static fn (BundleNode $choice): bool => $template->covers($choice->entityTypeId, $choice->bundle),
    ));

    // When the template names none of the bundles, the item keeps all of them.
    return $kept === [] ? $item : $item->withChoices($kept);
  }

}
