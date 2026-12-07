<?php

declare(strict_types=1);

namespace Drupal\oe_ai_assistant\Plugin\EntityReferenceSelection;

use Drupal\Core\Entity\Attribute\EntityReferenceSelection;
use Drupal\Core\Entity\Plugin\EntityReferenceSelection\DefaultSelection;
use Drupal\Core\StringTranslation\TranslatableMarkup;

/**
 * Restricts node types to creatable ones with an enabled drafting template.
 */
#[EntityReferenceSelection(
  id: 'ai_draftable_node_type_selection',
  label: new TranslatableMarkup('AI draftable node type selection'),
  entity_types: ['node_type'],
  group: 'ai_draftable_node_type_selection',
  weight: 0,
)]
class DraftableNodeTypeSelection extends DefaultSelection {

  /**
   * {@inheritdoc}
   */
  protected function buildEntityQuery($match = NULL, $match_operator = 'CONTAINS') {
    $query = parent::buildEntityQuery($match, $match_operator);

    $target_type = $this->getConfiguration()['target_type'];
    $id_key = $this->entityTypeManager->getDefinition($target_type)->getKey('id');

    $storage = $this->entityTypeManager->getStorage('ai_drafting_template');
    $ids = $storage->getQuery()->accessCheck(FALSE)->condition('status', TRUE)->execute();

    $access_handler = $this->entityTypeManager->getAccessControlHandler('node');
    $bundles = [];
    /** @var \Drupal\oe_ai_assistant\Entity\AiDraftingTemplate $template */
    foreach ($storage->loadMultiple($ids) as $template) {
      $bundle = $template->getContentType();
      // Check create access as we collect the bundles, so the parent's limit
      // and count only see types the user can create.
      if (!isset($bundles[$bundle]) && $access_handler->createAccess($bundle)) {
        $bundles[$bundle] = TRUE;
      }
    }

    if ($bundles === []) {
      $query->notExists($id_key);
      return $query;
    }

    $query->condition($id_key, array_keys($bundles), 'IN');
    return $query;
  }

}
