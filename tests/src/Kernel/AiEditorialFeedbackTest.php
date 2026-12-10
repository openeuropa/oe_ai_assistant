<?php

declare(strict_types=1);

namespace Drupal\Tests\oe_ai_assistant\Kernel;

use Drupal\ai_neuron\Entity\NeuronMessage;
use Drupal\ai_neuron\Entity\NeuronMessageInterface;
use Drupal\oe_ai_assistant\Entity\AiEditorialSessionInterface;
use PHPUnit\Framework\Attributes\Group;

/**
 * Kernel tests for the AI editorial feedback entity.
 */
#[Group('oe_ai_assistant')]
class AiEditorialFeedbackTest extends AiEditorialSessionKernelTestBase {

  /**
   * Tests that each bundle carries the fields of its own kind of feedback.
   */
  public function testBundleFields(): void {
    $bundles = $this->container->get('entity_type.bundle.info')
      ->getBundleInfo('ai_editorial_feedback');
    $this->assertSame(['draft', 'message'], array_keys($bundles));

    $fieldManager = $this->container->get('entity_field.manager');
    $rating = $fieldManager->getFieldDefinitions('ai_editorial_feedback', 'message');
    $draft = $fieldManager->getFieldDefinitions('ai_editorial_feedback', 'draft');

    $this->assertArrayHasKey('rating', $rating);
    $this->assertArrayHasKey('remark', $rating);
    $this->assertArrayNotHasKey('quality', $rating);
    $this->assertArrayNotHasKey('issues', $rating);

    $this->assertArrayHasKey('quality', $draft);
    $this->assertArrayHasKey('issues', $draft);
    $this->assertArrayHasKey('remark', $draft);
    $this->assertArrayNotHasKey('rating', $draft);

    $this->assertFalse($draft['quality']->isRequired());
    $this->assertFalse($draft['issues']->isRequired());
    $this->assertFalse($draft['remark']->isRequired());
  }

  /**
   * Tests the rules the field configuration enforces.
   */
  public function testFieldValidation(): void {
    $author = $this->createUser();
    $session = $this->createSession($author);
    $row = $this->createRow($session);
    // Validating the session reference runs an access-checked query that
    // only the owner of the session passes. As anonymous, every validate()
    // below would report one more violation than the test asserts.
    $this->container->get('account_switcher')->switchTo($author);

    $rating = $this->createFeedback($session, $row, $author, 'message', []);
    $this->assertSame(1, $rating->validate()->count(), 'A rating without a value is refused.');

    $rating->set('rating', 'up');
    $this->assertSame(0, $rating->validate()->count());

    $rating->set('rating', 'sideways');
    $this->assertSame(1, $rating->validate()->count(), 'A rating outside the allowed values is refused.');

    $evaluation = $this->createFeedback($session, $row, $author, 'draft', ['quality' => 9]);
    $this->assertSame(1, $evaluation->validate()->count(), 'A quality above five is refused.');

    $evaluation->set('quality', 4);
    $this->assertSame(0, $evaluation->validate()->count(), 'An evaluation that reports no issue is accepted.');

    $evaluation->set('issues', ['accuracy', 'other']);
    $this->assertSame(0, $evaluation->validate()->count());

    $evaluation->set('issues', ['accuracy', 'nonsense']);
    $this->assertSame(1, $evaluation->validate()->count(), 'An issue outside the allowed values is refused.');
  }

  /**
   * Tests that a draft evaluation needs a quality, an issue or a remark.
   */
  public function testEvaluationNeedsValue(): void {
    $author = $this->createUser();
    $session = $this->createSession($author);
    $row = $this->createRow($session);
    // Only the owner of the session passes the check on the session
    // reference. As anonymous, each validate() has one more violation.
    $this->container->get('account_switcher')->switchTo($author);

    $evaluation = $this->createFeedback($session, $row, $author, 'draft', []);
    $this->assertSame(1, $evaluation->validate()->count(), 'An evaluation with no value is refused.');

    // A remark of only spaces has no text, so it is not a value.
    $evaluation->set('remark', '   ');
    $this->assertSame(1, $evaluation->validate()->count(), 'A remark of only spaces is refused.');

    // Each of the three fields is enough alone.
    $values = [
      'quality' => 3,
      'issues' => ['layout'],
      'remark' => 'The dates are wrong.',
    ];
    foreach ($values as $field => $value) {
      $evaluation = $this->createFeedback($session, $row, $author, 'draft', [$field => $value]);
      $this->assertSame(0, $evaluation->validate()->count(), "An evaluation with only $field is accepted.");
    }

    // The rule does not apply to a rating.
    $rating = $this->createFeedback($session, $row, $author, 'message', ['rating' => 'up']);
    $this->assertSame(0, $rating->validate()->count(), 'A rating without a remark is accepted.');
  }

  /**
   * Tests that a saved feedback reports its session, row, owner and label.
   */
  public function testAccessors(): void {
    $author = $this->createUser();
    // The apostrophe is the point of this name. A label that escapes its
    // placeholders would read D&#039;Amico.
    $author->setUsername("D'Amico")->save();
    $session = $this->createSession($author);
    $row = $this->createRow($session);

    $feedback = $this->createFeedback($session, $row, $author, 'message', ['rating' => 'up']);
    $feedback->save();

    $this->assertSame($session->id(), $feedback->getSession()?->id());
    $this->assertSame($row->id(), $feedback->getMessage()?->id());
    $this->assertSame((int) $author->id(), (int) $feedback->getOwnerId());
    $this->assertGreaterThan(0, $feedback->getCreatedTime());
    $this->assertSame("Message by D'Amico", $feedback->label());
  }

  /**
   * Tests that deleting a session deletes the feedback it collected.
   */
  public function testSessionDeleteRemovesFeedback(): void {
    $author = $this->createUser();
    $session = $this->createSession($author);
    $other = $this->createSession($author);
    $row = $this->createRow($session);
    $otherRow = $this->createRow($other);

    $this->createFeedback($session, $row, $author, 'message', ['rating' => 'up'])->save();
    $this->createFeedback($other, $otherRow, $author, 'message', ['rating' => 'down'])->save();

    $storage = $this->container->get('entity_type.manager')->getStorage('ai_editorial_feedback');
    $this->assertCount(2, $storage->loadMultiple());

    $session->delete();

    $left = $storage->loadMultiple();
    $this->assertCount(1, $left);
    $this->assertSame($other->id(), reset($left)->getSession()?->id());
  }

  /**
   * Creates an assistant row in the editorial thread of a session.
   */
  protected function createRow(AiEditorialSessionInterface $session): NeuronMessageInterface {
    $row = NeuronMessage::create([
      'bundle' => 'editorial_session',
      'thread_id' => $session->editorialThread(),
      'message_id' => 'test-' . ++$this->testEntityCounter,
      'role' => 'assistant',
      'turn' => 1,
      'complete' => TRUE,
      'content' => json_encode([['type' => 'text', 'content' => 'A reply.']], JSON_THROW_ON_ERROR),
      'oe_ai_session' => $session->id(),
    ]);
    $row->save();

    return $row;
  }

  /**
   * Creates an unsaved feedback on a row.
   */
  protected function createFeedback(AiEditorialSessionInterface $session, NeuronMessageInterface $row, $author, string $type, array $values) {
    return $this->container->get('entity_type.manager')
      ->getStorage('ai_editorial_feedback')
      ->create([
        'type' => $type,
        'session' => $session->id(),
        'message' => $row->id(),
        'target_id' => $row->get('message_id')->value,
        'uid' => $author->id(),
      ] + $values);
  }

}
