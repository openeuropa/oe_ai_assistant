<?php

declare(strict_types=1);

namespace Drupal\oe_ai_assistant\Plugin\NeuronWorkflow\DraftContent\Nodes;

use Drupal\Component\Utility\Crypt;
use Drupal\oe_ai_assistant\Entity\Bundle\ContentCreationSessionInterface;
use Drupal\oe_ai_assistant\Neuron\Chat\Messages\EditorialAssistantMessage;
use Drupal\oe_ai_assistant\Plugin\NeuronWorkflow\DraftContent\DraftContentResources;
use Drupal\oe_ai_assistant\Plugin\NeuronWorkflow\Drafting\Nodes\ValidateNode;
use NeuronAI\Agent\Adapters\Events\ActivityStreamEvent;
use NeuronAI\Workflow\Node;

/**
 * Base class for a node that writes a draft one field group at a time.
 */
abstract class GroupDraftingNodeBase extends Node {

  /**
   * Runs the drafter of one group and reports the values it wrote.
   *
   * @param \Drupal\oe_ai_assistant\Plugin\NeuronWorkflow\DraftContent\DraftContentResources $resources
   *   What this run shares.
   * @param array $group
   *   The group definition, with its id and its schema slice.
   * @param string $run
   *   The run this draft belongs to.
   * @param string $task
   *   What to tell the drafter.
   * @param \Drupal\oe_ai_assistant\Entity\Bundle\ContentCreationSessionInterface|null $session
   *   The session the drafter reads its tone and documents from. Defaults to
   *   the run's session.
   *
   * @return array
   *   The field values the drafter wrote.
   *
   * @throws \Drupal\oe_ai_assistant\Exception\SchemaRetriesExhaustedException
   *   When no answer of the drafter matched the group schema.
   */
  protected function draftGroup(DraftContentResources $resources, array $group, string $run, string $task, ?ContentCreationSessionInterface $session = NULL): array {
    $state = $resources->workflows->createWorkflow('draft_group', [], [
      'session' => $session ?? $resources->session,
      'group' => (string) $group['groupId'],
      'schema' => (array) $group['schemaSlice'],
      'task' => $task,
      'run' => $run,
    ])->run();

    return (array) $state->get(ValidateNode::FIELDS_KEY, []);
  }

  /**
   * What the editor set up, as a draft of this run records it.
   *
   * We store the labels next to the IDs, so a draft keeps
   * what the editor saw even if a term or a template is renamed later. The
   * file name and the extracted text are dropped, because a draft records
   * which documents were used and not what they contain.
   *
   * @param \Drupal\oe_ai_assistant\Entity\Bundle\ContentCreationSessionInterface $session
   *   The session to read it from.
   *
   * @return array
   *   The snapshot.
   */
  protected function snapshot(ContentCreationSessionInterface $session): array {
    return [
      'tone' => $session->getTone(),
      'template' => $session->getTemplate(),
      'documents' => array_map(static function (array $document): array {
        unset($document['filename'], $document['extract']);
        return $document;
      }, $session->getDocuments()),
    ];
  }

  /**
   * Keeps the draft in a thread of its own.
   *
   * No model has to read a draft back, and no agent runs on this thread, so
   * a record can be as large as the content type needs. The message names
   * its version and the store writes that to the row's own column, so a
   * reader can ask for a single draft.
   *
   * @param \Drupal\oe_ai_assistant\Plugin\NeuronWorkflow\DraftContent\DraftContentResources $resources
   *   What this run shares.
   * @param array $draft
   *   The record of the run: its version, the run that wrote it, its status,
   *   the snapshot of what the editor set up, the groups with the status each
   *   one reached, the schema groups it was written against, and the field
   *   values.
   */
  protected function storeDraft(DraftContentResources $resources, array $draft): void {
    $message = (new EditorialAssistantMessage(json_encode($draft)))
      ->setDraftVersion((string) $draft['version']);

    $resources->store->append($resources->session->draftsThread(), $message);
  }

  /**
   * Reports where one group of the run stands.
   *
   * @param string $type
   *   The activity type: drafting or amending.
   * @param string $callId
   *   The call this run answers.
   * @param array $group
   *   The group being written, with its id and its label.
   * @param string $status
   *   What is happening to it: drafting, drafted or failed.
   * @param int $index
   *   Which group of the run this is, counting from one.
   * @param int $total
   *   How many groups the run writes.
   *
   * @return \NeuronAI\Agent\Adapters\Events\ActivityStreamEvent
   *   The progress event.
   */
  protected function progress(string $type, string $callId, array $group, string $status, int $index, int $total): ActivityStreamEvent {
    $groupId = (string) $group['groupId'];

    // The card updates the row whose id matches the event's. One reply can
    // write two drafts over the same groups, so with the group id alone the
    // second draft would reset the rows the first one filled. Adding the
    // call id gives each draft its own rows.
    return new ActivityStreamEvent(
      id: sprintf('%s:%s.%s', $type, $callId, $groupId),
      type: $type,
      data: [
        'callId' => $callId,
        'group' => $groupId,
        'label' => (string) ($group['label'] ?? $groupId),
        'status' => $status,
        'index' => $index,
        'total' => $total,
      ],
    );
  }

  /**
   * Builds the id that names the drafter conversations of one attempt.
   *
   * A retried step reuses the version it got the first time. With only the
   * prefix and the version in the id, the retry would reuse the drafter
   * threads of the failed attempt, and the drafter would answer from that
   * conversation. The random suffix keeps the two attempts apart.
   *
   * @param string $prefix
   *   The kind of run: draft or amend.
   * @param string $version
   *   The version this run writes.
   *
   * @return string
   *   The run id.
   */
  protected function runId(string $prefix, string $version): string {
    return sprintf('%s_%s.%s', $prefix, $version, Crypt::randomBytesBase64(4));
  }

}
