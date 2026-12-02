<?php

declare(strict_types=1);

namespace Drupal\Tests\oe_ai_assistant\Kernel;

use Drupal\ai_neuron\Entity\NeuronMessage;
use Drupal\oe_ai_assistant\Entity\AiEditorialFeedbackInterface;
use Drupal\oe_ai_assistant\Entity\AiEditorialSessionInterface;
use Drupal\user\UserInterface;
use PHPUnit\Framework\Attributes\Group;

/**
 * Kernel tests for access to AI editorial feedback and to its session.
 */
#[Group('oe_ai_assistant')]
class AiEditorialFeedbackAccessTest extends AiEditorialSessionKernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    $this->installEntitySchema('ai_editorial_feedback');
  }

  /**
   * Tests who may read, edit and delete a feedback.
   */
  public function testFeedbackAccess(): void {
    $owner = $this->createUser();
    $other = $this->createUser();
    $auditor = $this->createUser(['audit ai editorial session']);
    $admin = $this->createUser(['administer ai editorial sessions']);

    $session = $this->createSession($owner);
    $feedback = $this->createFeedback($session, $owner);

    $this->assertTrue($feedback->access('view', $owner));
    $this->assertTrue($feedback->access('update', $owner));
    $this->assertTrue($feedback->access('delete', $owner));

    // An auditor reads feedback somebody else gave, and changes none of it.
    $this->assertTrue($feedback->access('view', $auditor));
    $this->assertFalse($feedback->access('update', $auditor));
    $this->assertFalse($feedback->access('delete', $auditor));

    // Another editor has no access to the session, so none to its feedback.
    $this->assertFalse($feedback->access('view', $other));
    $this->assertFalse($feedback->access('update', $other));

    $this->assertTrue($feedback->access('view', $admin));
    $this->assertTrue($feedback->access('delete', $admin));
  }

  /**
   * Tests that an auditor edits the feedback they gave themselves.
   */
  public function testAuditorEditsOwnFeedback(): void {
    $owner = $this->createUser();
    $auditor = $this->createUser(['audit ai editorial session']);

    $session = $this->createSession($owner);
    $feedback = $this->createFeedback($session, $auditor);

    $this->assertTrue($feedback->access('update', $auditor));
    $this->assertTrue($feedback->access('delete', $auditor));
    $this->assertFalse($feedback->access('update', $owner));
  }

  /**
   * Tests that creating feedback follows view access on its session.
   */
  public function testCreateAccess(): void {
    $owner = $this->createUser();
    $other = $this->createUser();
    $auditor = $this->createUser(['audit ai editorial session']);

    $session = $this->createSession($owner);
    $handler = $this->container->get('entity_type.manager')
      ->getAccessControlHandler('ai_editorial_feedback');

    $this->assertTrue($handler->createAccess('message', $owner, ['session' => $session]));
    $this->assertTrue($handler->createAccess('message', $auditor, ['session' => $session]));
    $this->assertFalse($handler->createAccess('message', $other, ['session' => $session]));
    // A caller that passes no session gets no access.
    $this->assertFalse($handler->createAccess('message', $owner));
  }

  /**
   * Tests that the auditor permission opens a session somebody else started.
   */
  public function testAuditorSessionAccess(): void {
    $owner = $this->createUser();
    $other = $this->createUser();
    $auditor = $this->createUser(['audit ai editorial session']);

    $session = $this->createSession($owner);

    $this->assertTrue($session->access('view', $auditor));
    $this->assertTrue($session->access('update', $auditor));
    $this->assertFalse($session->access('delete', $auditor));
    $this->assertFalse($session->access('view', $other));
  }

  /**
   * Creates a rating on a conversation row of the session.
   */
  protected function createFeedback(AiEditorialSessionInterface $session, UserInterface $author): AiEditorialFeedbackInterface {
    $message = NeuronMessage::create([
      'bundle' => 'editorial_session',
      'thread_id' => $session->editorialThread(),
      'message_id' => 'test-' . $this->testEntityCounter,
      'role' => 'assistant',
      'turn' => 1,
      'complete' => TRUE,
      'content' => json_encode([['type' => 'text', 'text' => 'A reply.']], JSON_THROW_ON_ERROR),
      'oe_ai_session' => $session->id(),
    ]);
    $message->save();

    /** @var \Drupal\oe_ai_assistant\Entity\AiEditorialFeedbackInterface $feedback */
    $feedback = $this->container->get('entity_type.manager')
      ->getStorage('ai_editorial_feedback')
      ->create([
        'type' => 'message',
        'session' => $session->id(),
        'message' => $message->id(),
        'uid' => $author->id(),
        'rating' => 'up',
      ]);
    $feedback->save();

    return $feedback;
  }

}
