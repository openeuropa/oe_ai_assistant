<?php

declare(strict_types=1);

namespace Drupal\Tests\oe_ai_assistant\Unit\Neuron;

use Drupal\oe_ai_assistant\Neuron\Chat\Messages\Stream\Adapters\PatchedVercelAIAdapter;
use Drupal\Tests\UnitTestCase;
use NeuronAI\Chat\Messages\Stream\Chunks\TextChunk;
use NeuronAI\Workflow\Streaming\ProtocolEvent;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests the message frames the patched Vercel adapter writes.
 */
#[Group('oe_ai_assistant')]
class PatchedVercelAIAdapterTest extends UnitTestCase {

  /**
   * Tests that a turn of two messages opens each one once, in order.
   */
  public function testMessagesOfOneTurn(): void {
    $adapter = new PatchedVercelAIAdapter();

    $frames = [];
    foreach ([
      new TextChunk('msg_a', 'Hello '),
      new TextChunk('msg_a', 'there.'),
      new TextChunk('msg_b', 'Saved.'),
    ] as $chunk) {
      foreach ($adapter->transform($chunk) as $frame) {
        assert($frame instanceof ProtocolEvent);
        $frames[] = $frame->type === 'start'
          ? 'start:' . $frame->data['messageId']
          : $frame->type;
      }
    }

    // The client reads every frame between two starts as part of the
    // message that opened first, and a repeated start makes it discard
    // the open text part.
    $this->assertSame([
      'start:msg_a',
      'text-start',
      'text-delta',
      'text-delta',
      'text-end',
      'start:msg_b',
      'text-start',
      'text-delta',
    ], $frames);
  }

}
