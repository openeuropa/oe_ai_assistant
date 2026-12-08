<?php

declare(strict_types=1);

namespace Drupal\oe_ai_assistant;

use Drupal\Core\Entity\ContentEntityTypeInterface;
use Drupal\Core\Entity\Sql\SqlContentEntityStorageSchema;

/**
 * Adds the unique key that allows one feedback per kind, message and user.
 */
class AiEditorialFeedbackStorageSchema extends SqlContentEntityStorageSchema {

  /**
   * {@inheritdoc}
   */
  protected function getEntitySchema(ContentEntityTypeInterface $entity_type, $reset = FALSE): array {
    $schema = parent::getEntitySchema($entity_type, $reset);

    // Without this key, two posts that arrive together both find no entry
    // to update. Both insert, and the user holds two entries on one
    // message. AiEditorialSession::saveFeedback() catches the insert this
    // key refuses and writes the later post over the entry already there.
    $schema[$entity_type->getBaseTable()]['unique keys']['ai_editorial_feedback__target'] = [
      'type',
      'session',
      'message',
      'uid',
    ];

    return $schema;
  }

}
