<?php

declare(strict_types=1);

namespace Drupal\oe_ai_assistant\Plugin\NeuronTool;

use Drupal\ai_neuron\Attribute\NeuronTool;
use Drupal\ai_neuron\Tools\NeuronToolPluginBase;
use Drupal\Core\Plugin\Context\EntityContextDefinition;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\oe_ai_assistant\Entity\Bundle\ContentCreationSessionInterface;

/**
 * Lists the removed documents the current draft must not draw on.
 *
 * Only the group drafter gets this tool. The editorial agent keeps its tool
 * results in its thread and re-sends them on every turn, so giving it the
 * archived summaries would bring removed documents back into the chat.
 */
#[NeuronTool(
  id: 'context_get_archived_documents',
  description: 'Returns the documents the editor removed from this session, which this draft'
  . ' must not draw on: each one\'s ID, title and summary. A subject the instructions name'
  . ' that matches one of these came from a removed document.',
  label: new TranslatableMarkup('Get archived documents'),
  context_definitions: [
    'session' => new EntityContextDefinition(
      data_type: 'entity:ai_editorial_session',
      label: new TranslatableMarkup('Editorial session'),
    ),
  ],
)]
final class GetArchivedDocumentsNeuronTool extends NeuronToolPluginBase {

  /**
   * Returns the off-limits documents as JSON.
   */
  public function __invoke(): string {
    $session = $this->getContextValue('session');
    $archived = $session instanceof ContentCreationSessionInterface ? $session->getArchivedDocuments() : [];

    $documents = array_map(static function (array $document): array {
      $summary = trim((string) ($document['summary'] ?? ''));

      return [
        'id' => (string) ($document['id'] ?? ''),
        'title' => (string) ($document['title'] ?? ''),
        'summary' => $summary !== '' ? $summary : NULL,
      ];
    }, $archived);

    return (string) json_encode(['documents' => $documents], JSON_INVALID_UTF8_SUBSTITUTE);
  }

}
