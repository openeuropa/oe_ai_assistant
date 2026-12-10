<?php

declare(strict_types=1);

namespace Drupal\oe_ai_assistant;

use Drupal\Core\Entity\ContentEntityTypeInterface;
use Drupal\Core\Entity\Sql\SqlContentEntityStorageSchema;
use Drupal\Core\Field\FieldStorageDefinitionInterface;

/**
 * Adds the unique key that limits a user to one feedback per kind and target.
 */
class AiEditorialFeedbackStorageSchema extends SqlContentEntityStorageSchema {

  /**
   * {@inheritdoc}
   */
  protected function getEntitySchema(ContentEntityTypeInterface $entity_type, $reset = FALSE): array {
    $schema = parent::getEntitySchema($entity_type, $reset);

    // Two requests that arrive together both find no feedback to update.
    // Both insert, and one user gets two entries on one target. This key
    // refuses the second insert. AiEditorialSession::saveFeedback()
    // catches that and writes the later values on the entry already stored.
    $schema[$entity_type->getBaseTable()]['unique keys']['ai_editorial_feedback__target'] = [
      'type',
      'session',
      'target_id',
      'uid',
    ];

    return $schema;
  }

  /**
   * {@inheritdoc}
   */
  protected function getSharedTableFieldSchema(FieldStorageDefinitionInterface $storage_definition, $table_name, array $column_mapping): array {
    $schema = parent::getSharedTableFieldSchema($storage_definition, $table_name, $column_mapping);

    // MySQL allows a duplicate row when a column of a unique key holds
    // NULL. The key on the base table would then take a second rating on
    // one target. Core marks a column NOT NULL only for an entity key,
    // and target_id is not one of them.
    // @see \Drupal\comment\CommentStorageSchema::getSharedTableFieldSchema()
    if ($storage_definition->getName() === 'target_id') {
      $schema['fields']['target_id']['not null'] = TRUE;
    }

    return $schema;
  }

}
