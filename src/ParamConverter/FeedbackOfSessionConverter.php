<?php

declare(strict_types=1);

namespace Drupal\oe_ai_assistant\ParamConverter;

use Drupal\Core\ParamConverter\ParamConverterInterface;
use Drupal\oe_ai_assistant\Entity\AiEditorialFeedbackInterface;
use Symfony\Component\Routing\Route;

/**
 * Loads a feedback only when the path names the session that holds it.
 */
class FeedbackOfSessionConverter implements ParamConverterInterface {

  /**
   * Class constructor.
   *
   * @param \Drupal\Core\ParamConverter\ParamConverterInterface $entityConverter
   *   Core's entity converter, which loads the feedback.
   */
  public function __construct(
    private readonly ParamConverterInterface $entityConverter,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function convert($value, $definition, $name, array $defaults): ?AiEditorialFeedbackInterface {
    $feedback = $this->entityConverter->convert($value, $definition, $name, $defaults);
    if (!$feedback instanceof AiEditorialFeedbackInterface) {
      return NULL;
    }

    // The session in the path and the session of the feedback can disagree.
    // The route only checks access on the feedback, so the page would open
    // under a session that does not hold it. Core takes a converter that
    // returns NULL as a parameter it could not convert, and answers 404.
    // Nothing upcasts the session on this route, so $defaults holds its
    // raw id and not a session entity.
    $sessionId = (string) ($defaults['ai_editorial_session'] ?? '');

    return (string) $feedback->getSession()?->id() === $sessionId ? $feedback : NULL;
  }

  /**
   * {@inheritdoc}
   */
  public function applies($definition, $name, Route $route): bool {
    if (($definition['type'] ?? '') !== 'entity:ai_editorial_feedback') {
      return FALSE;
    }

    // There is only a pair to check when the session is in the path.
    // Core's entity converter handles every other route on its own.
    return str_contains($route->getPath(), '{ai_editorial_session}');
  }

}
