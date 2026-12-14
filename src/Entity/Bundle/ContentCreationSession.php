<?php

declare(strict_types=1);

namespace Drupal\oe_ai_assistant\Entity\Bundle;

use Drupal\Core\Entity\EntityStorageInterface;
use Drupal\oe_ai_assistant\Entity\AiEditorialDraftInterface;
use Drupal\oe_ai_assistant\Entity\AiEditorialSession;
use Drupal\oe_ai_assistant\Service\AiEditorialContextInterface;
use Drupal\oe_ai_assistant\Service\Drafting\ContextDocumentRepository;
use Drupal\oe_ai_assistant\Service\DraftingSchemaProviderInterface;
use Drupal\oe_ai_assistant\Utility\DraftVersion;

/**
 * Bundle class for the content creation session.
 *
 * It answers what the session drafts with, and what it drafted so far. The
 * agents that prompt a model and the tools that answer the model both ask, so
 * the reading is here rather than in either.
 */
class ContentCreationSession extends AiEditorialSession implements ContentCreationSessionInterface {

  /**
   * What the editor set up, read on first use.
   */
  protected ?array $brief = NULL;

  /**
   * {@inheritdoc}
   */
  public function getTone(): ?array {
    return $this->brief()['tone'];
  }

  /**
   * {@inheritdoc}
   */
  public function getTemplate(): ?array {
    return $this->brief()['template'];
  }

  /**
   * {@inheritdoc}
   */
  public function getDocuments(): array {
    return $this->brief()['documents'];
  }

  /**
   * {@inheritdoc}
   */
  public function getDocument(string $id): ?array {
    foreach ($this->getDocuments() as $document) {
      if ((string) ($document['id'] ?? '') === $id) {
        return $document;
      }
    }

    return NULL;
  }

  /**
   * {@inheritdoc}
   */
  public function getFieldGroups(): array {
    return $this->brief()['groups'];
  }

  /**
   * {@inheritdoc}
   */
  public function withDraftContext(array $context): static {
    $ids = array_map('strval', array_column((array) ($context['documents'] ?? []), 'id'));
    $session = clone $this;
    $session->brief = [
      'tone' => $context['tone'] ?? NULL,
      'template' => $context['template'] ?? NULL,
      'documents' => array_values(array_filter(
        $this->getDocuments(),
        static fn (array $document): bool => in_array((string) ($document['id'] ?? ''), $ids, TRUE),
      )),
    ] + $this->brief();

    return $session;
  }

  /**
   * {@inheritdoc}
   */
  public function recordDraft(array $record): AiEditorialDraftInterface {
    $record['version'] = DraftVersion::normalize((string) $record['version']);
    $draft = $this->draftStorage()->create([
      'session' => $this->id(),
      'version' => $record['version'],
      'record' => json_encode($record),
    ]);
    assert($draft instanceof AiEditorialDraftInterface);
    $draft->save();

    return $draft;
  }

  /**
   * {@inheritdoc}
   */
  public function drafts(): array {
    $drafts = array_values($this->draftStorage()->loadByProperties(['session' => (int) $this->id()]));
    usort($drafts, static fn (AiEditorialDraftInterface $a, AiEditorialDraftInterface $b): int => DraftVersion::compare($a->getVersion(), $b->getVersion()));

    return $drafts;
  }

  /**
   * {@inheritdoc}
   */
  public function countDrafts(): int {
    return count($this->draftResults());
  }

  /**
   * {@inheritdoc}
   *
   * Two paths write drafts of one session, and each numbers its own. A count
   * would hand the editor a number they already saw, so the next major
   * version follows the highest one stored.
   */
  public function nextMajorVersion(): string {
    $versions = $this->storedVersions();

    return $versions === []
      ? '1.0'
      : DraftVersion::incrementMajor(end($versions));
  }

  /**
   * {@inheritdoc}
   *
   * We number a revision after the highest minor its major has reached, not
   * after the version it started from. So amending "1.1" when another
   * amendment already took "1.2" gives us "1.3".
   */
  public function nextMinorVersion(string $version): string {
    $major = DraftVersion::major($version);
    $underMajor = array_values(array_filter(
      $this->storedVersions(),
      static fn (string $stored): bool => DraftVersion::major($stored) === $major,
    ));

    $latest = $underMajor === [] ? DraftVersion::normalize($version) : end($underMajor);

    return DraftVersion::incrementMinor($latest);
  }

  /**
   * Returns the versions already stored for this session, lowest first.
   *
   * We query the version column directly, so we don't load and decode every
   * record just to read its version.
   *
   * @return string[]
   *   The versions, sorted.
   */
  private function storedVersions(): array {
    $versions = \Drupal::database()->select('ai_editorial_draft', 'd')
      ->fields('d', ['version'])
      ->condition('d.session', (int) $this->id())
      ->execute()
      ->fetchCol();

    return DraftVersion::sort(array_map('strval', $versions));
  }

  /**
   * {@inheritdoc}
   */
  public function listDrafts(): array {
    $drafts = [];
    foreach ($this->draftResults() as $result) {
      if (self::hasFailed($result)) {
        continue;
      }
      $version = (string) $result['version'];
      $drafts[] = [
        'name' => sprintf('Draft %s', DraftVersion::normalize($version)),
        'version' => $version,
        'context' => $result['context'],
      ];
    }

    return $drafts;
  }

  /**
   * {@inheritdoc}
   */
  public function getDraftContent(string $version): ?array {
    $result = $this->draftResult($version);
    if ($result === NULL || self::hasFailed($result)) {
      return NULL;
    }

    return [
      'fields' => $result['fields'] ?? [],
      'templateId' => $result['context']['template']['id'] ?? NULL,
    ];
  }

  /**
   * {@inheritdoc}
   */
  public function getDraftRun(string $version): ?array {
    return $this->draftResult($version);
  }

  /**
   * Says whether a stored record is a run that failed.
   *
   * @param array $result
   *   The stored record.
   *
   * @return bool
   *   TRUE when the run failed.
   */
  private static function hasFailed(array $result): bool {
    return ($result['status'] ?? NULL) === 'failed';
  }

  /**
   * Reads what the editor set up, once.
   *
   * This reads the labels with the ids, so a draft records what the editor
   * saw even if someone renames a term or a template later. One reading also
   * tells every reader of this session the same thing.
   *
   * @return array
   *   The tone, the template, the documents and the groups.
   *
   * @throws \InvalidArgumentException
   *   When the stored template or tone is not one the bundle can draft with.
   */
  private function brief(): array {
    if ($this->brief !== NULL) {
      return $this->brief;
    }

    $schemaProvider = \Drupal::service(DraftingSchemaProviderInterface::class);
    $bundle = $this->getContentType();
    $template = $schemaProvider->resolveTemplate(
      self::ENTITY_TYPE_ID,
      $bundle,
      (string) $this->get('template')->target_id,
    );
    $toneId = (string) $this->get('tone')->target_id;

    return $this->brief = [
      'tone' => $toneId === ''
        ? NULL
        : \Drupal::service(AiEditorialContextInterface::class)->getTone($toneId),
      'template' => $template === NULL ? NULL : ['id' => $template->id(), 'label' => $template->label()],
      'documents' => \Drupal::service(ContextDocumentRepository::class)->describe($this),
      'groups' => $schemaProvider->groups(self::ENTITY_TYPE_ID, $bundle, $template?->id()),
    ];
  }

  /**
   * Collects every stored record of this session, in version order.
   *
   * The drafting run writes one record per run, which a run that failed
   * writes too. So the callers that hand a draft to the editor drop the
   * failed ones, and the ones that report what happened keep them.
   *
   * @return array
   *   One entry per run, each {version, run, status, context, groups,
   *   schemaGroups, fields, error}, plus "amends" on an amended draft.
   */
  private function draftResults(): array {
    return array_map(
      static fn (AiEditorialDraftInterface $draft): array => $draft->getRecord(),
      $this->drafts(),
    );
  }

  /**
   * Reads the record of one run, by the version the run took.
   *
   * @param string $version
   *   The version to read.
   *
   * @return array|null
   *   The record, or NULL when the session stored no such version.
   */
  private function draftResult(string $version): ?array {
    return $this->loadDraft($version)?->getRecord();
  }

  /**
   * Loads the draft stored under one version.
   *
   * @param string $version
   *   The version, in any spelling DraftVersion::normalize() accepts.
   *
   * @return \Drupal\oe_ai_assistant\Entity\AiEditorialDraftInterface|null
   *   The draft, or NULL when the session stored no such version.
   */
  private function loadDraft(string $version): ?AiEditorialDraftInterface {
    $drafts = $this->draftStorage()->loadByProperties([
      'session' => (int) $this->id(),
      'version' => DraftVersion::normalize($version),
    ]);
    $draft = reset($drafts);

    return $draft instanceof AiEditorialDraftInterface ? $draft : NULL;
  }

  /**
   * Returns the storage of the draft entity.
   */
  private function draftStorage(): EntityStorageInterface {
    return \Drupal::entityTypeManager()->getStorage('ai_editorial_draft');
  }

}
