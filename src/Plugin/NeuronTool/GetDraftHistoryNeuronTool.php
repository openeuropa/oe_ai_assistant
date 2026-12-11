<?php

declare(strict_types=1);

namespace Drupal\oe_ai_assistant\Plugin\NeuronTool;

use Drupal\ai_neuron\Attribute\NeuronTool;
use Drupal\ai_neuron\Tools\NeuronToolPluginBase;
use Drupal\Core\Plugin\Context\EntityContextDefinition;
use Drupal\Core\StringTranslation\TranslatableMarkup;

/**
 * Lists the drafts generated in the session being served.
 *
 * Each entry carries the "Draft N.m" name the editor sees and the
 * provenance snapshot stored at generation time. The session comes from the
 * turn, so the model cannot read another session's history.
 */
#[NeuronTool(
  id: 'drafting_get_history',
  description: 'Returns the drafts generated in this session, one entry per version'
  . ' ("Draft 1.0", "Draft 2.0", and so on), each with the tone, template and'
  . ' documents that produced it. Refer to drafts by these names; the user'
  . ' sees the same names. Call it for a question about earlier drafts.',
  label: new TranslatableMarkup('Get draft history'),
  context_definitions: [
    'session' => new EntityContextDefinition(
      data_type: 'entity:ai_editorial_session',
      label: new TranslatableMarkup('Editorial session'),
    ),
  ],
)]
final class GetDraftHistoryNeuronTool extends NeuronToolPluginBase {

  /**
   * Returns the drafts of the session.
   *
   * @return array
   *   The drafts, under a 'drafts' key.
   */
  public function __invoke(): array {
    return ['drafts' => $this->getContextValue('session')->listDrafts()];
  }

}
