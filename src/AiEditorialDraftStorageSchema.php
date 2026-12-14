<?php

declare(strict_types=1);

namespace Drupal\oe_ai_assistant;

use Drupal\Core\Entity\ContentEntityTypeInterface;
use Drupal\Core\Entity\Sql\SqlContentEntityStorageSchema;
use Drupal\Core\Field\FieldStorageDefinitionInterface;

/**
 * Adds the unique key that limits a session to one draft per version.
 */
class AiEditorialDraftStorageSchema extends SqlContentEntityStorageSchema {

  /**
   * {@inheritdoc}
   */
  protected function getEntitySchema(ContentEntityTypeInterface $entity_type, $reset = FALSE): array {
    $schema = parent::getEntitySchema($entity_type, $reset);

    // Two runs that start at the same time read the same stored versions and
    // pick the same next one. Without this key we'd save two drafts called
    // "Draft 2.0". With it, the second save fails.
    $schema[$entity_type->getBaseTable()]['unique keys']['ai_editorial_draft__session_version'] = [
      'session',
      'version',
    ];

    return $schema;
  }

  /**
   * {@inheritdoc}
   */
  protected function getSharedTableFieldSchema(FieldStorageDefinitionInterface $storage_definition, $table_name, array $column_mapping): array {
    $schema = parent::getSharedTableFieldSchema($storage_definition, $table_name, $column_mapping);

    // A unique key doesn't stop duplicates when one of its columns is NULL,
    // and core only makes entity key columns NOT NULL. So we do it here.
    // @see \Drupal\oe_ai_assistant\AiEditorialFeedbackStorageSchema
    $name = $storage_definition->getName();
    if ($name === 'session' || $name === 'version') {
      $schema['fields'][$name]['not null'] = TRUE;
    }

    return $schema;
  }

}
