<?php

declare(strict_types=1);

namespace Drupal\oe_ai_assistant\Form;

use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Entity\ContentEntityForm;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Messenger\MessengerTrait;
use Drupal\Core\Session\AccountInterface;
use Drupal\oe_ai_assistant\TransparencyNoticeFilteredMarkup;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Lean creation form for AI editorial sessions.
 */
class AiEditorialSessionAddForm extends ContentEntityForm {

  use MessengerTrait;

  /**
   * The current user.
   */
  protected AccountInterface $currentUserAccount;

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): static {
    /** @var static $form */
    $form = parent::create($container);
    $form->currentUserAccount = $container->get('current_user');
    return $form;
  }

  /**
   * {@inheritdoc}
   */
  public function form(array $form, FormStateInterface $form_state): array {
    // On a rebuild, reflect the chosen content type on the entity before the
    // widgets build, so the template options are scoped to that bundle. The
    // submitted value is read from the raw input because processed form values
    // are not populated yet when form() runs.
    $input = $form_state->getUserInput();
    $chosenType = $input['content_type'] ?? NULL;
    if (is_array($chosenType)) {
      $chosenType = $chosenType[0]['target_id'] ?? ($chosenType['target_id'] ?? NULL);
    }

    // A required select with exactly one valid option is pre-selected by
    // the browser without firing 'change', so updateTemplateElement's AJAX
    // is never triggered.
    if ($chosenType === NULL && $this->entity->get('content_type')->isEmpty()) {
      $options = $this->getDraftableContentTypeOptions();
      if (count($options) === 1) {
        $chosenType = array_key_first($options);
      }
    }

    // The select placeholder submits '_none'; treat it as no selection so
    // AJAX rebuilds (e.g. the context documents add-more button) do not
    // store it on the entity as a real content type.
    if (is_string($chosenType) && $chosenType !== '' && $chosenType !== '_none') {
      $this->entity->set('content_type', $chosenType);
      $this->entity->set('template', NULL);
    }
    // Load the settings config once and reuse it for both the transparency
    // notice markup and the cacheable dependency added at the end of the
    // method.
    $config = $this->config('oe_ai_assistant.settings');
    $form['transparency_notice'] = [
      '#type' => 'container',
      '#markup' => TransparencyNoticeFilteredMarkup::create($config->get('transparency_notice')),
      '#weight' => -100,
    ];
    $form = parent::form($form, $form_state);

    $form['label'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Label'),
      '#default_value' => $this->entity->get('label')->value ?? '',
      '#required' => TRUE,
      '#description' => $this->t('Label for the session.'),
    ];

    // Regenerate the template options whenever the content type changes.
    $form['content_type']['widget']['#ajax'] = [
      'callback' => '::updateTemplateElement',
      'wrapper' => 'ai-editorial-session-template',
      'event' => 'change',
    ];
    $form['template']['#prefix'] = '<div id="ai-editorial-session-template">';
    $form['template']['#suffix'] = '</div>';

    CacheableMetadata::createFromRenderArray($form)
      ->addCacheableDependency($config)
      ->applyTo($form);

    return $form;
  }

  /**
   * AJAX callback returning the rebuilt template element.
   *
   * @param array $form
   *   The rebuilt form.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The form state.
   *
   * @return array
   *   The template form element, scoped to the chosen content type.
   */
  public function updateTemplateElement(array $form, FormStateInterface $form_state): array {
    return $form['template'];
  }

  /**
   * {@inheritdoc}
   */
  public function save(array $form, FormStateInterface $form_state): int {
    $this->entity->set('label', $form_state->getValue('label'));
    $this->entity->setOwnerId((int) $this->currentUserAccount->id());

    $status = parent::save($form, $form_state);

    $this->messenger()->addStatus($this->t('Created AI editorial session %label.', [
      '%label' => $this->entity->label(),
    ]));
    $form_state->setRedirectUrl($this->entity->toUrl('canonical'));

    return $status;
  }

  /**
   * Returns node type options the current user can create.
   *
   * @param array<string, string> $content_types
   *   The content types to filter by create access permissions.
   *
   * @return array<string, string>
   *   A map of node type IDs to labels.
   */
  protected function checkTypesAccess(array $content_types): array {
    $accessHandler = $this->entityTypeManager->getAccessControlHandler('node');
    $options = [];
    foreach ($content_types as $type => $label) {
      if ($accessHandler->createAccess($type)) {
        $options[$type] = $label;
      }
    }

    return $options;
  }

  /**
   * Helper function to return the content_type options the widget will render.
   *
   * Mirrors the widget's own selection handler (ai_draftable_node_type_selection):
   * bundles with an enabled drafting template. No create-access filtering
   * here, unlike checkTypesAccess() — the widget doesn't filter by it either,
   * so adding it would make this report a single option when several still
   * show in the select.
   *
   * @return array<string, string>
   *   A map of node type IDs to labels.
   */
  protected function getDraftableContentTypeOptions(): array {
    $templateStorage = $this->entityTypeManager->getStorage('ai_drafting_template');
    $ids = $templateStorage->getQuery()->accessCheck(FALSE)->condition('status', TRUE)->execute();

    $nodeTypeStorage = $this->entityTypeManager->getStorage('node_type');
    $options = [];
    foreach ($templateStorage->loadMultiple($ids) as $template) {
      $bundle = $template->getContentType();
      if (!isset($options[$bundle]) && ($nodeType = $nodeTypeStorage->load($bundle))) {
        $options[$bundle] = $nodeType->label();
      }
    }

    return $options;
  }

}
