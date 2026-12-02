<?php

declare(strict_types=1);

namespace Drupal\oe_ai_assistant\Routing;

use Drupal\Core\Entity\EntityTypeInterface;
use Drupal\Core\Entity\Routing\AdminHtmlRouteProvider;
use Symfony\Component\Routing\Route;

/**
 * Provides the admin HTML routes of AI editorial feedback.
 */
class AiEditorialFeedbackHtmlRouteProvider extends AdminHtmlRouteProvider {

  /**
   * {@inheritdoc}
   *
   * The path of a feedback carries its session, so that the breadcrumb leads
   * back to the session and its feedback page. Core only upcasts the entity
   * the route is for, so the session is declared as a parameter here.
   */
  protected function getCanonicalRoute(EntityTypeInterface $entity_type): ?Route {
    $route = parent::getCanonicalRoute($entity_type);
    if ($route === NULL) {
      return NULL;
    }

    $parameters = $route->getOption('parameters') ?? [];
    $parameters['ai_editorial_session'] = ['type' => 'entity:ai_editorial_session'];
    $route->setOption('parameters', $parameters);

    return $route;
  }

}
