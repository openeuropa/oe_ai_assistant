<?php

declare(strict_types=1);

namespace Drupal\oe_ai_assistant\Entity;

use Drupal\Core\Entity\Attribute\ContentEntityType;
use Drupal\Core\Entity\ContentEntityBase;
use Drupal\Core\Entity\EntityTypeInterface;
use Drupal\Core\Field\BaseFieldDefinition;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\oe_ai_assistant\AiEditorialDraftStorageSchema;

/**
 * Defines the draft stored by one drafting or amending run of a session.
 *
 * We write the record once, as the run left it, and never update it.
 */
#[ContentEntityType(
  id: 'ai_editorial_draft',
  label: new TranslatableMarkup('AI editorial draft'),
  label_collection: new TranslatableMarkup('AI editorial drafts'),
  label_singular: new TranslatableMarkup('AI editorial draft'),
  label_plural: new TranslatableMarkup('AI editorial drafts'),
  entity_keys: [
    'id' => 'id',
    'uuid' => 'uuid',
  ],
  handlers: [
    'storage_schema' => AiEditorialDraftStorageSchema::class,
  ],
  base_table: 'ai_editorial_draft',
  admin_permission: 'administer ai editorial sessions',
)]
class AiEditorialDraft extends ContentEntityBase implements AiEditorialDraftInterface {

  /**
   * {@inheritdoc}
   */
  public function getSession(): ?AiEditorialSessionInterface {
    $session = $this->get('session')->entity;

    return $session instanceof AiEditorialSessionInterface ? $session : NULL;
  }

  /**
   * {@inheritdoc}
   */
  public function getVersion(): string {
    return (string) $this->get('version')->value;
  }

  /**
   * {@inheritdoc}
   */
  public function getCreatedTime(): int {
    return (int) $this->get('created')->value;
  }

  /**
   * {@inheritdoc}
   */
  public function getStatus(): string {
    return (string) ($this->getRecord()['status'] ?? '');
  }

  /**
   * {@inheritdoc}
   */
  public function getContext(): array {
    return (array) ($this->getRecord()['context'] ?? []);
  }

  /**
   * {@inheritdoc}
   */
  public function getGroups(): array {
    return (array) ($this->getRecord()['groups'] ?? []);
  }

  /**
   * {@inheritdoc}
   */
  public function getDraftedFields(): array {
    return (array) ($this->getRecord()['fields'] ?? []);
  }

  /**
   * {@inheritdoc}
   */
  public function getRecord(): array {
    $record = json_decode((string) $this->get('record')->value, TRUE);

    return is_array($record) ? $record : [];
  }

  /**
   * {@inheritdoc}
   */
  public static function baseFieldDefinitions(EntityTypeInterface $entity_type): array {
    $fields = parent::baseFieldDefinitions($entity_type);

    $fields['session'] = BaseFieldDefinition::create('entity_reference')
      ->setLabel(t('Session'))
      ->setDescription(t('The session the draft belongs to.'))
      ->setSetting('target_type', 'ai_editorial_session')
      ->setRequired(TRUE);

    $fields['version'] = BaseFieldDefinition::create('string')
      ->setLabel(t('Version'))
      ->setDescription(t('The version of the draft, as "major.minor".'))
      ->setSetting('max_length', 32)
      ->setRequired(TRUE);

    $fields['created'] = BaseFieldDefinition::create('created')
      ->setLabel(t('Created'))
      ->setDescription(t('The time that the draft was stored.'));

    $fields['record'] = BaseFieldDefinition::create('string_long')
      ->setLabel(t('Record'))
      ->setDescription(t('The record of the run, as JSON.'))
      ->setRequired(TRUE);

    return $fields;
  }

}
