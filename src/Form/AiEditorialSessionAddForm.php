<?php

declare(strict_types=1);

namespace Drupal\oe_ai_assistant\Form;

use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Entity\ContentEntityForm;
use Drupal\Core\Entity\EntityReferenceSelection\SelectionPluginManagerInterface;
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
   * The entity reference selection plugin manager.
   */
  protected SelectionPluginManagerInterface $selectionPluginManager;

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): static {
    /** @var static $form */
    $form = parent::create($container);
    $form->currentUserAccount = $container->get('current_user');
    $form->selectionPluginManager = $container->get('plugin.manager.entity_reference_selection');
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

    // A required select with a single option comes back pre-selected by the
    // browser, and no 'change' event fires, so the AJAX callback never runs.
    // Treat that option as chosen here, otherwise the template widget would
    // never be scoped to a bundle.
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
   * Returns the content_type options the widget will render.
   *
   * We go through the field's own selection handler, so this list always
   * matches what the widget itself offers.
   *
   * @return array<string, string>
   *   A map of node type IDs to labels.
   */
  protected function getDraftableContentTypeOptions(): array {
    $field_definition = $this->entity->get('content_type')->getFieldDefinition();
    $handler = $this->selectionPluginManager->getSelectionHandler($field_definition, $this->entity);

    $options = [];
    foreach ($handler->getReferenceableEntities() as $bundle_options) {
      $options += $bundle_options;
    }

    return $options;
  }

}
