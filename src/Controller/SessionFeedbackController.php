<?php

declare(strict_types=1);

namespace Drupal\oe_ai_assistant\Controller;

use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Controller\ControllerBase;
use Drupal\Core\Datetime\DateFormatterInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\oe_ai_assistant\Entity\AiEditorialFeedbackInterface;
use Drupal\oe_ai_assistant\Entity\AiEditorialSessionInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Renders the feedback an editorial session collected.
 */
final class SessionFeedbackController extends ControllerBase {

  public function __construct(
    private readonly DateFormatterInterface $dateFormatter,
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): static {
    return new static(
      $container->get('date.formatter'),
    );
  }

  /**
   * Returns the page title for the feedback route.
   *
   * @param \Drupal\oe_ai_assistant\Entity\AiEditorialSessionInterface $ai_editorial_session
   *   The session whose feedback this page shows.
   *
   * @return \Drupal\Core\StringTranslation\TranslatableMarkup
   *   The page title.
   */
  public function title(AiEditorialSessionInterface $ai_editorial_session): TranslatableMarkup {
    return $this->t('Feedback: @label', ['@label' => $ai_editorial_session->label()]);
  }

  /**
   * Builds the feedback page of a session, oldest entry first.
   *
   * @param \Drupal\oe_ai_assistant\Entity\AiEditorialSessionInterface $ai_editorial_session
   *   The session whose feedback this page shows.
   *
   * @return array
   *   The render array: one table of every feedback the session collected.
   */
  public function view(AiEditorialSessionInterface $ai_editorial_session): array {
    $entries = $this->feedbackOf($ai_editorial_session);

    $rows = [];
    foreach ($entries as $entry) {
      $rows[] = [
        $entry->id(),
        (string) ($entry->get('type')->entity?->label() ?? $entry->bundle()),
        (string) ($entry->getOwner()?->getDisplayName() ?? '-'),
        $this->summary($entry),
        $entry->get('feedback_comment')->value === NULL ? $this->t('No') : $this->t('Yes'),
        $this->dateFormatter->format($entry->getCreatedTime(), 'short'),
        $this->dateFormatter->format($entry->getChangedTime(), 'short'),
        [
          'data' => [
            '#type' => 'operations',
            '#links' => [
              'view' => [
                'title' => $this->t('View'),
                'url' => $entry->toUrl(),
              ],
            ],
          ],
        ],
      ];
    }

    $build['feedback'] = [
      '#type' => 'table',
      '#header' => [
        $this->t('ID'),
        $this->t('Type'),
        $this->t('User'),
        $this->t('Summary'),
        $this->t('Comment'),
        $this->t('Created'),
        $this->t('Updated'),
        $this->t('Operations'),
      ],
      '#rows' => $rows,
      '#empty' => $this->t('This session has no feedback yet.'),
    ];

    $definition = $this->entityTypeManager()->getDefinition('ai_editorial_feedback');
    $cacheability = CacheableMetadata::createFromObject($ai_editorial_session)
      ->addCacheContexts($definition->getListCacheContexts())
      ->addCacheTags($definition->getListCacheTags())
      // Every row names a user and formats two dates. A rename has to reach
      // the page, and two admins in two zones cannot share one render.
      ->addCacheContexts(['timezone']);
    foreach ($entries as $entry) {
      // A cancelled account leaves the reference dangling. Core reads NULL
      // as a dependency it cannot cache, drops the page to max-age 0 and
      // deprecates the call, so an entry without an owner adds nothing.
      $owner = $entry->getOwner();
      if ($owner !== NULL) {
        $cacheability->addCacheableDependency($owner);
      }
    }
    $cacheability->applyTo($build);

    return $build;
  }

  /**
   * Loads the feedback of a session, oldest first.
   *
   * @param \Drupal\oe_ai_assistant\Entity\AiEditorialSessionInterface $session
   *   The session to read.
   *
   * @return \Drupal\oe_ai_assistant\Entity\AiEditorialFeedbackInterface[]
   *   The feedback entities.
   */
  private function feedbackOf(AiEditorialSessionInterface $session): array {
    $storage = $this->entityTypeManager()->getStorage('ai_editorial_feedback');
    $entries = $storage->loadByProperties(['session' => $session->id()]);
    // loadByProperties() keys the entries by id, and ids grow with time.
    // Sorting the keys is enough to put the oldest entry first.
    ksort($entries);

    return array_values($entries);
  }

  /**
   * Summarises a feedback entry in one line.
   *
   * @param \Drupal\oe_ai_assistant\Entity\AiEditorialFeedbackInterface $entry
   *   The feedback to summarise.
   *
   * @return \Drupal\Core\StringTranslation\TranslatableMarkup
   *   The summary.
   */
  private function summary(AiEditorialFeedbackInterface $entry): TranslatableMarkup {
    if ($entry->bundle() === 'message') {
      return $entry->get('rating')->value === 'up'
        ? $this->t('Thumbs up')
        : $this->t('Thumbs down');
    }

    $quality = $entry->get('quality')->value;

    return $this->t('@stars, @issues', [
      '@stars' => $quality === NULL
        ? $this->t('no rating')
        : $this->t('@quality/5 stars', ['@quality' => $quality]),
      '@issues' => $this->formatPlural($entry->get('issues')->count(), '1 issue', '@count issues'),
    ]);
  }

}
