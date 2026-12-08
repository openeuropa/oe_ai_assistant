<?php

declare(strict_types=1);

namespace Drupal\oe_ai_assistant\ParamConverter;

use Drupal\Core\Entity\EntityInterface;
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
    // The manager converts the parameters in the order the route lists
    // them, so the session is an id here and an entity on a route that
    // declares it first.
    $session = $defaults['ai_editorial_session'] ?? NULL;
    $sessionId = $session instanceof EntityInterface ? $session->id() : $session;

    return (string) $feedback->getSession()?->id() === (string) $sessionId ? $feedback : NULL;
  }

  /**
   * {@inheritdoc}
   */
  public function applies($definition, $name, Route $route): bool {
    if (($definition['type'] ?? '') !== 'entity:ai_editorial_feedback') {
      return FALSE;
    }

    return isset(($route->getOption('parameters') ?? [])['ai_editorial_session']);
  }

}
