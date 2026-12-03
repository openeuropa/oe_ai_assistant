<?php

declare(strict_types=1);

namespace Drupal\oe_ai_assistant\Entity;

use Drupal\Core\Config\Entity\ConfigEntityBundleBase;
use Drupal\Core\Entity\Attribute\ConfigEntityType;
use Drupal\Core\Entity\EntityDeleteForm;
use Drupal\Core\Entity\Routing\AdminHtmlRouteProvider;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\oe_ai_assistant\AiEditorialFeedbackTypeListBuilder;
use Drupal\oe_ai_assistant\Form\AiEditorialFeedbackTypeForm;

/**
 * Defines the AI editorial feedback bundle entity.
 *
 * The module ships the two bundles it collects feedback for. The forms and
 * the route provider below are there for Field UI, which hangs "Manage
 * fields" off the bundle's edit form. That route is the
 * field_ui_base_route of the feedback entity, and without it the fields
 * configured per bundle cannot be managed.
 */
#[ConfigEntityType(
  id: 'ai_editorial_feedback_type',
  label: new TranslatableMarkup('AI editorial feedback type'),
  label_collection: new TranslatableMarkup('AI editorial feedback types'),
  label_singular: new TranslatableMarkup('AI editorial feedback type'),
  label_plural: new TranslatableMarkup('AI editorial feedback types'),
  bundle_of: 'ai_editorial_feedback',
  config_prefix: 'ai_editorial_feedback_type',
  admin_permission: 'administer ai editorial sessions',
  entity_keys: [
    'id' => 'id',
    'label' => 'label',
    'uuid' => 'uuid',
  ],
  handlers: [
    'list_builder' => AiEditorialFeedbackTypeListBuilder::class,
    'form' => [
      'add' => AiEditorialFeedbackTypeForm::class,
      'edit' => AiEditorialFeedbackTypeForm::class,
      'delete' => EntityDeleteForm::class,
    ],
    'route_provider' => [
      'html' => AdminHtmlRouteProvider::class,
    ],
  ],
  links: [
    'collection' => '/admin/config/ai-editorial/feedback-types',
    'add-form' => '/admin/config/ai-editorial/feedback-types/add',
    'edit-form' => '/admin/config/ai-editorial/feedback-types/{ai_editorial_feedback_type}',
    'delete-form' => '/admin/config/ai-editorial/feedback-types/{ai_editorial_feedback_type}/delete',
  ],
  label_count: [
    'singular' => '@count AI editorial feedback type',
    'plural' => '@count AI editorial feedback types',
  ],
  config_export: [
    'id',
    'label',
    'description',
  ],
)]
class AiEditorialFeedbackType extends ConfigEntityBundleBase {

  /**
   * The machine name.
   */
  protected string $id = '';

  /**
   * The human readable name.
   */
  protected string $label = '';

  /**
   * What this kind of feedback collects.
   */
  protected string $description = '';

  /**
   * Returns what this kind of feedback collects.
   */
  public function getDescription(): string {
    return $this->description;
  }

}
