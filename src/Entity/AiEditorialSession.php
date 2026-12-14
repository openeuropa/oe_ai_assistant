<?php

declare(strict_types=1);

namespace Drupal\oe_ai_assistant\Entity;

use Drupal\ai_neuron\Entity\NeuronMessageInterface;
use Drupal\Core\Database\IntegrityConstraintViolationException;
use Drupal\Core\Entity\ContentEntityBase;
use Drupal\Core\Entity\EntityStorageException;
use Drupal\Core\Entity\EntityChangedTrait;
use Drupal\Core\Entity\EntityStorageInterface;
use Drupal\Core\Entity\EntityTypeInterface;
use Drupal\Core\Entity\Query\QueryInterface;
use Drupal\Core\Field\BaseFieldDefinition;
use Drupal\node\NodeInterface;
use Drupal\oe_ai_assistant\Exception\FeedbackValidationException;
use Drupal\user\EntityOwnerTrait;

/**
 * Defines the AI editorial session entity.
 *
 * @ContentEntityType(
 *   id = "ai_editorial_session",
 *   label = @Translation("AI editorial session"),
 *   label_collection = @Translation("AI Editorial Sessions"),
 *   label_singular = @Translation("AI editorial session"),
 *   label_plural = @Translation("AI editorial sessions"),
 *   bundle_label = @Translation("AI editorial session type"),
 *   handlers = {
 *     "list_builder" = "Drupal\oe_ai_assistant\AiEditorialSessionListBuilder",
 *     "access" = "Drupal\oe_ai_assistant\AiEditorialSessionAccessControlHandler",
 *     "form" = {
 *       "add" = "Drupal\oe_ai_assistant\Form\AiEditorialSessionAddForm",
 *       "delete" = "Drupal\Core\Entity\ContentEntityDeleteForm",
 *     },
 *     "route_provider" = {
 *       "html" = "Drupal\oe_ai_assistant\Routing\AiEditorialSessionHtmlRouteProvider",
 *     },
 *   },
 *   entity_keys = {
 *     "id" = "id",
 *     "uuid" = "uuid",
 *     "bundle" = "type",
 *     "label" = "label",
 *     "owner" = "uid",
 *   },
 *   base_table = "ai_editorial_session",
 *   admin_permission = "administer ai editorial sessions",
 *   collection_permission = "view_update own sessions",
 *   bundle_entity_type = "ai_editorial_session_type",
 *   links = {
 *     "canonical" = "/admin/content/ai/{ai_editorial_session}",
 *     "history" = "/admin/content/ai/{ai_editorial_session}/history",
 *     "activity" = "/admin/content/ai/{ai_editorial_session}/activity",
 *     "feedback" = "/admin/content/ai/{ai_editorial_session}/feedback",
 *     "add-page" = "/admin/content/ai/add",
 *     "add-form" = "/admin/content/ai/add/{ai_editorial_session_type}",
 *     "delete-form" = "/admin/content/ai/{ai_editorial_session}/delete",
 *     "collection" = "/admin/content/ai",
 *   },
 * )
 */
class AiEditorialSession extends ContentEntityBase implements AiEditorialSessionInterface {

  use EntityChangedTrait;
  use EntityOwnerTrait;

  /**
   * Session status: active.
   */
  public const STATUS_ACTIVE = 'active';

  /**
   * Session status: completed.
   */
  public const STATUS_COMPLETED = 'completed';

  /**
   * Session status: abandoned.
   */
  public const STATUS_ABANDONED = 'abandoned';

  /**
   * {@inheritdoc}
   */
  public function preSave(EntityStorageInterface $storage): void {
    parent::preSave($storage);

    if ($this->getOwnerId() === NULL) {
      $this->setOwnerId(0);
    }

    if ($this->get('status')->isEmpty()) {
      $this->set('status', self::STATUS_ACTIVE);
    }

    if ($this->get('label')->isEmpty()) {
      // Default label from the human readable bundle label, never the
      // bundle machine name.
      $bundle = \Drupal::entityTypeManager()
        ->getStorage('ai_editorial_session_type')
        ->load($this->bundle());
      $bundle_label = (string) ($bundle?->label() ?? $this->bundle());
      $date = \Drupal::service('date.formatter')->format(
        \Drupal::time()->getRequestTime(),
        'custom',
        'Y-m-d'
      );
      $this->set('label', $bundle_label . ' - ' . $date);
    }
  }

  /**
   * {@inheritdoc}
   */
  public function getContentType(): string {
    return (string) $this->get('content_type')->target_id;
  }

  /**
   * {@inheritdoc}
   */
  public function getStatus(): string {
    return (string) $this->get('status')->value;
  }

  /**
   * {@inheritdoc}
   */
  public function setStatus(string $status): AiEditorialSessionInterface {
    $this->set('status', $status);
    return $this;
  }

  /**
   * {@inheritdoc}
   */
  public function getNode(): ?NodeInterface {
    $entity = $this->get('node')->entity;
    return $entity instanceof NodeInterface ? $entity : NULL;
  }

  /**
   * {@inheritdoc}
   */
  public function setNode(int $nid): AiEditorialSessionInterface {
    $this->set('node', $nid);
    return $this;
  }

  /**
   * {@inheritdoc}
   */
  public function conversationThreads(): array {
    $threads = [];
    foreach ($this->conversationRows() as $row) {
      $threads[(string) $row->get('thread_id')->value][] = $row;
    }

    return $threads;
  }

  /**
   * {@inheritdoc}
   */
  public function editorialThread(): string {
    return 'editorial.session_' . $this->id();
  }

  /**
   * {@inheritdoc}
   */
  public function conversationThread(string $threadId): array {
    $rows = \Drupal::entityTypeManager()
      ->getStorage('neuron_message')
      ->loadByProperties(['oe_ai_session' => (int) $this->id(), 'thread_id' => $threadId]);
    // Keyed by row id, so sorting the keys is what puts the oldest first.
    ksort($rows);

    return array_values($rows);
  }

  /**
   * {@inheritdoc}
   */
  public function conversationToolResults(): array {
    $results = [];
    foreach ($this->conversationRows() as $row) {
      $results = array_merge($results, $row->getToolResults());
    }

    return $results;
  }

  /**
   * {@inheritdoc}
   */
  public function deleteConversation(): void {
    $storage = \Drupal::entityTypeManager()->getStorage('neuron_message');
    $storage->delete($storage->loadByProperties(['oe_ai_session' => (int) $this->id()]));
  }

  /**
   * {@inheritdoc}
   */
  public function recordActivity(ActivityType $type, string $message, array $arguments = [], ?int $uid = NULL): void {
    // A format that does not match its arguments is a mistake in the
    // caller, and sprintf() raises ArgumentCountError for it. The catch
    // below answers for the storage, so the message is built before it.
    $text = $arguments === [] ? $message : sprintf($message, ...$arguments);

    try {
      $this->activityStorage()->create([
        'session' => $this->id(),
        'type' => $type->value,
        'uid' => $uid ?? \Drupal::currentUser()->id(),
        // The created field defaults to the time the request came in. A
        // chat request can draft for a minute, so two drafts of one reply
        // would share one timestamp. We take the current time here.
        'created' => \Drupal::time()->getCurrentTime(),
        'message' => $text,
      ])->save();
    }
    catch (\Throwable $e) {
      // The caller has already made the change it reports, for example
      // a saved tone. If this write throws, the editor gets a 500 for a
      // change that did save. So we log the failure and return.
      \Drupal::logger('oe_ai_assistant')->error('The activity of session @session could not be recorded: @message', [
        '@session' => (string) $this->id(),
        '@message' => $e->getMessage(),
        'exception' => $e,
      ]);
    }
  }

  /**
   * {@inheritdoc}
   */
  public function getLatestActivity(?int $limit = NULL): array {
    $storage = $this->activityStorage();
    // Two entries can share a second, so we sort by id and not by the
    // created time. The query gives us the newest entries first, and
    // ksort() puts them back in the order they happened.
    $query = $this->activityQuery()->sort('id', 'DESC');
    if ($limit !== NULL) {
      $query->range(0, $limit);
    }
    $ids = $query->execute();
    $entries = $storage->loadMultiple($ids);
    ksort($entries);

    return array_values($entries);
  }

  /**
   * {@inheritdoc}
   */
  public function deleteActivity(): void {
    $storage = $this->activityStorage();
    $storage->delete($storage->loadMultiple($this->activityQuery()->execute()));
  }

  /**
   * {@inheritdoc}
   */
  public function deleteDrafts(): void {
    $storage = \Drupal::entityTypeManager()->getStorage('ai_editorial_draft');
    $storage->delete($storage->loadByProperties(['session' => (int) $this->id()]));
  }

  /**
   * {@inheritdoc}
   */
  public function feedback(?int $uid = NULL): array {
    $conditions = ['session' => $this->id()];
    if ($uid !== NULL) {
      $conditions['uid'] = $uid;
    }
    $entries = $this->feedbackStorage()->loadByProperties($conditions);
    ksort($entries);

    return array_values($entries);
  }

  /**
   * {@inheritdoc}
   */
  public function ownFeedback(NeuronMessageInterface $row, string $type, string $target, ?int $uid = NULL): ?AiEditorialFeedbackInterface {
    $found = $this->feedbackStorage()->loadByProperties([
      'type' => $type,
      'session' => $this->id(),
      'message' => $row->id(),
      'target_id' => $target,
      'uid' => $uid ?? \Drupal::currentUser()->id(),
    ]);
    // The base table has a unique key on kind, target and user, so this
    // query matches at most one entry.
    $feedback = reset($found);

    return $feedback instanceof AiEditorialFeedbackInterface ? $feedback : NULL;
  }

  /**
   * {@inheritdoc}
   */
  public function saveFeedback(NeuronMessageInterface $row, string $type, string $target, array $values): AiEditorialFeedbackInterface {
    try {
      return $this->writeFeedback($row, $type, $target, $values);
    }
    catch (EntityStorageException $e) {
      if (!$e->getPrevious() instanceof IntegrityConstraintViolationException) {
        throw $e;
      }
      // Our insert hit the unique key, so a request that arrived with ours
      // saved its feedback first. Calling writeFeedback() again finds that
      // entry and stores our values on it, so the later post wins.
      return $this->writeFeedback($row, $type, $target, $values);
    }
  }

  /**
   * {@inheritdoc}
   */
  public function deleteFeedback(): void {
    $storage = $this->feedbackStorage();
    $storage->delete($storage->loadByProperties(['session' => $this->id()]));
  }

  /**
   * Creates or updates the current user's feedback and stores the values.
   *
   * @throws \Drupal\oe_ai_assistant\Exception\FeedbackValidationException
   *   When a field refuses one of the values.
   * @throws \Drupal\Core\Entity\EntityStorageException
   *   When the storage refuses the save, a unique key violation included.
   */
  private function writeFeedback(NeuronMessageInterface $row, string $type, string $target, array $values): AiEditorialFeedbackInterface {
    $feedback = $this->ownFeedback($row, $type, $target) ?? $this->feedbackStorage()->create([
      'type' => $type,
      'session' => $this->id(),
      'message' => $row->id(),
      'target_id' => $target,
      'uid' => \Drupal::currentUser()->id(),
    ]);
    assert($feedback instanceof AiEditorialFeedbackInterface);

    // Each save replaces all the values of the feedback. A field that is
    // not in the request becomes NULL.
    foreach (['rating', 'quality', 'issues', 'remark'] as $field) {
      if ($feedback->hasField($field)) {
        $feedback->set($field, $values[$field] ?? NULL);
      }
    }

    // The request contract refuses an empty remark, but spaces alone
    // pass its minLength. Stored as they are, they count as a remark.
    // The feedback page prints Yes in its Remark column, and
    // get-messages returns the spaces.
    $remark = trim((string) $feedback->get('remark')->value);
    $feedback->set('remark', $remark === '' ? NULL : $remark);

    $violations = $feedback->validate();
    if ($violations->count() > 0) {
      throw new FeedbackValidationException($violations);
    }
    $feedback->save();

    return $feedback;
  }

  /**
   * Returns the storage that holds the feedback entries.
   */
  private function feedbackStorage(): EntityStorageInterface {
    return \Drupal::entityTypeManager()->getStorage('ai_editorial_feedback');
  }

  /**
   * Returns the storage that holds the activity entries.
   */
  private function activityStorage(): EntityStorageInterface {
    return \Drupal::entityTypeManager()->getStorage('ai_editorial_session_activity');
  }

  /**
   * Starts a query over the activity entries of this session.
   *
   * Callers reach these entries only through the session, and the
   * session's own access check has already run. So the query skips the
   * access check.
   */
  private function activityQuery(): QueryInterface {
    return $this->activityStorage()->getQuery()
      ->accessCheck(FALSE)
      ->condition('session', (int) $this->id());
  }

  /**
   * The stored messages of this session, oldest first.
   *
   * Read by the reference the message store stamps on every row it writes, so
   * nothing here depends on how a thread ID is spelled.
   *
   * @return \Drupal\ai_neuron\Entity\NeuronMessageInterface[]
   *   The stored messages.
   */
  private function conversationRows(): array {
    $rows = \Drupal::entityTypeManager()
      ->getStorage('neuron_message')
      ->loadByProperties(['oe_ai_session' => (int) $this->id()]);
    // Keyed by row id, so sorting the keys is what puts the oldest first.
    ksort($rows);

    return $rows;
  }

  /**
   * {@inheritdoc}
   */
  public static function baseFieldDefinitions(EntityTypeInterface $entity_type): array {
    $fields = parent::baseFieldDefinitions($entity_type);

    $fields['type']
      ->setLabel(t('Session type'))
      ->setDescription(t('The AI editorial session bundle.'));

    $fields['label'] = BaseFieldDefinition::create('string')
      ->setLabel(t('Label'))
      ->setDescription(t('The human-readable label for the session.'))
      ->setSetting('max_length', 255)
      ->setDisplayConfigurable('view', TRUE);

    $fields['uid'] = BaseFieldDefinition::create('entity_reference')
      ->setLabel(t('Owner'))
      ->setDescription(t('The user who created the session.'))
      ->setSetting('target_type', 'user')
      ->setDefaultValueCallback(static::class . '::getDefaultEntityOwner')
      ->setDisplayConfigurable('view', TRUE);

    $fields['status'] = BaseFieldDefinition::create('list_string')
      ->setLabel(t('Status'))
      ->setDescription(t('The session lifecycle status.'))
      ->setRequired(TRUE)
      ->setSettings([
        'allowed_values' => [
          self::STATUS_ACTIVE => 'Active',
          self::STATUS_COMPLETED => 'Completed',
          self::STATUS_ABANDONED => 'Abandoned',
        ],
      ])
      ->setDefaultValue(self::STATUS_ACTIVE)
      ->setDisplayConfigurable('view', TRUE);

    $fields['created'] = BaseFieldDefinition::create('created')
      ->setLabel(t('Created'))
      ->setDescription(t('The time that the session was created.'));

    $fields['changed'] = BaseFieldDefinition::create('changed')
      ->setLabel(t('Changed'))
      ->setDescription(t('The time that the session was last edited.'));

    return $fields;
  }

}
