<?php

declare(strict_types=1);

namespace Drupal\oe_ai_assistant\Entity;

use Drupal\ai_neuron\Entity\NeuronMessageInterface;
use Drupal\Component\Render\PlainTextOutput;
use Drupal\Core\Entity\Attribute\ContentEntityType;
use Drupal\Core\Entity\ContentEntityBase;
use Drupal\Core\Entity\EntityChangedTrait;
use Drupal\Core\Entity\EntityTypeInterface;
use Drupal\oe_ai_assistant\Routing\AiEditorialFeedbackHtmlRouteProvider;
use Drupal\Core\Field\BaseFieldDefinition;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\oe_ai_assistant\AiEditorialFeedbackAccessControlHandler;
use Drupal\oe_ai_assistant\AiEditorialFeedbackStorageSchema;
use Drupal\oe_ai_assistant\AiEditorialFeedbackViewBuilder;
use Drupal\user\EntityOwnerTrait;

/**
 * Defines the feedback a user gave on one message of an editorial session.
 *
 * The bundle says which kind this is, either a thumbs up or down on an
 * assistant reply (message) or a review of a draft the session saved
 * (draft), and it carries the configured fields the user fills in. The base
 * fields below only record who gave the feedback, in which session, and on
 * which row of the conversation.
 */
#[ContentEntityType(
  id: 'ai_editorial_feedback',
  label: new TranslatableMarkup('AI editorial feedback'),
  label_collection: new TranslatableMarkup('AI editorial feedback'),
  label_singular: new TranslatableMarkup('AI editorial feedback entry'),
  label_plural: new TranslatableMarkup('AI editorial feedback entries'),
  bundle_label: new TranslatableMarkup('Feedback type'),
  entity_keys: [
    'id' => 'id',
    'uuid' => 'uuid',
    'bundle' => 'type',
    'owner' => 'uid',
  ],
  handlers: [
    'access' => AiEditorialFeedbackAccessControlHandler::class,
    'storage_schema' => AiEditorialFeedbackStorageSchema::class,
    'view_builder' => AiEditorialFeedbackViewBuilder::class,
    'route_provider' => [
      'html' => AiEditorialFeedbackHtmlRouteProvider::class,
    ],
  ],
  links: [
    'canonical' => '/admin/content/ai/{ai_editorial_session}/feedback/{ai_editorial_feedback}',
  ],
  base_table: 'ai_editorial_feedback',
  admin_permission: 'administer ai editorial sessions',
  bundle_entity_type: 'ai_editorial_feedback_type',
  field_ui_base_route: 'entity.ai_editorial_feedback_type.edit_form',
)]
class AiEditorialFeedback extends ContentEntityBase implements AiEditorialFeedbackInterface {

  use EntityChangedTrait;
  use EntityOwnerTrait;

  /**
   * {@inheritdoc}
   */
  public function label(): string {
    $type = $this->get('type')->entity?->label() ?? $this->bundle();

    $label = new TranslatableMarkup('@type by @user', [
      '@type' => $type,
      // Cancelling the account leaves the uid dangling, so getOwner() is NULL.
      '@user' => $this->getOwner()?->getDisplayName() ?? new TranslatableMarkup('a deleted user'),
    ]);

    // Casting a TranslatableMarkup to a string escapes its placeholders, so
    // the apostrophe in a name like D'Amico becomes &#039;. Whoever prints
    // the label escapes that again, and the user reads D&#039;Amico.
    return PlainTextOutput::renderFromHtml((string) $label);
  }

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
  public function getMessage(): ?NeuronMessageInterface {
    $message = $this->get('message')->entity;

    return $message instanceof NeuronMessageInterface ? $message : NULL;
  }

  /**
   * {@inheritdoc}
   */
  public function getCreatedTime(): int {
    return (int) $this->get('created')->value;
  }

  /**
   * {@inheritdoc}
   *
   * The canonical path of a feedback names its session, and core builds the
   * route parameters from the entity's own keys alone.
   */
  protected function urlRouteParameters($rel): array {
    return parent::urlRouteParameters($rel) + [
      'ai_editorial_session' => $this->get('session')->target_id,
    ];
  }

  /**
   * {@inheritdoc}
   */
  public static function baseFieldDefinitions(EntityTypeInterface $entity_type): array {
    $fields = parent::baseFieldDefinitions($entity_type);

    $fields['uid'] = BaseFieldDefinition::create('entity_reference')
      ->setLabel(t('User'))
      ->setDescription(t('The user who gave the feedback.'))
      ->setSetting('target_type', 'user')
      ->setDefaultValueCallback(static::class . '::getDefaultEntityOwner')
      ->setDisplayConfigurable('view', TRUE);

    $fields['session'] = BaseFieldDefinition::create('entity_reference')
      ->setLabel(t('Session'))
      ->setDescription(t('The session that holds the feedback.'))
      ->setSetting('target_type', 'ai_editorial_session')
      ->setRequired(TRUE)
      ->setDisplayConfigurable('view', TRUE);

    $fields['message'] = BaseFieldDefinition::create('entity_reference')
      ->setLabel(t('Message'))
      ->setDescription(t('The conversation row the feedback is about.'))
      ->setSetting('target_type', 'neuron_message')
      ->setRequired(TRUE);

    $fields['created'] = BaseFieldDefinition::create('created')
      ->setLabel(t('Created'))
      ->setDescription(t('The time the feedback was first given.'))
      ->setDisplayConfigurable('view', TRUE);

    $fields['changed'] = BaseFieldDefinition::create('changed')
      ->setLabel(t('Changed'))
      ->setDescription(t('The time the feedback was last edited.'))
      ->setDisplayConfigurable('view', TRUE);

    return $fields;
  }

}
