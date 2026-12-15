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

    // A unique key ignores rows with a NULL column, and core only makes
    // entity keys NOT NULL.
    // @see \Drupal\oe_ai_assistant\AiEditorialFeedbackStorageSchema
    $name = $storage_definition->getName();
    if ($name === 'session' || $name === 'version') {
      $schema['fields'][$name]['not null'] = TRUE;
    }

    return $schema;
  }

}
