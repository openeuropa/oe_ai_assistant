<?php

declare(strict_types=1);

namespace Drupal\schema_builder_test_entity\Entity;

use Drupal\Core\Entity\Attribute\ContentEntityType;
use Drupal\Core\Entity\ContentEntityBase;
use Drupal\Core\Entity\EntityTypeInterface;
use Drupal\Core\Field\BaseFieldDefinition;
use Drupal\Core\StringTranslation\TranslatableMarkup;

/**
 * Defines a test entity type with a "parent" and a "child" bundle.
 *
 * The "parent" bundle has a field that references both bundles. The "child"
 * bundle has fields with different settings and constraints.
 */
#[ContentEntityType(
  id: 'schema_builder_test_entity',
  label: new TranslatableMarkup('Schema Builder test entity'),
  entity_keys: [
    'id' => 'id',
    'bundle' => 'type',
    'label' => 'name',
  ],
  base_table: 'schema_builder_test_entity',
)]
final class TestEntity extends ContentEntityBase {

  /**
   * {@inheritdoc}
   */
  public static function baseFieldDefinitions(EntityTypeInterface $entity_type): array {
    $fields = parent::baseFieldDefinitions($entity_type);

    $fields['name'] = BaseFieldDefinition::create('string')
      ->setLabel(new TranslatableMarkup('Name'))
      ->setRequired(TRUE)
      ->setSetting('max_length', 64);

    $fields['excluded'] = BaseFieldDefinition::create('string')
      ->setLabel(new TranslatableMarkup('Excluded'));

    return $fields;
  }

  /**
   * {@inheritdoc}
   */
  public static function bundleFieldDefinitions(EntityTypeInterface $entity_type, $bundle, array $base_field_definitions): array {
    return match ($bundle) {
      'parent' => self::parentFields(),
      'child' => self::childFields(),
      default => [],
    };
  }

  /**
   * Returns the fields of the "parent" bundle.
   */
  private static function parentFields(): array {
    $fields['children'] = BaseFieldDefinition::create('entity_reference_revisions')
      ->setLabel(new TranslatableMarkup('Children'))
      ->setCardinality(BaseFieldDefinition::CARDINALITY_UNLIMITED)
      ->setSetting('target_type', 'schema_builder_test_entity')
      // The "parent" bundle references itself to test the recursion.
      ->setSetting('handler_settings', [
        'target_bundles' => ['child' => 'child', 'parent' => 'parent'],
      ]);

    return $fields;
  }

  /**
   * Returns the fields of the "child" bundle.
   */
  private static function childFields(): array {
    $fields['email'] = BaseFieldDefinition::create('email')
      ->setLabel(new TranslatableMarkup('Email'));

    $fields['rating'] = BaseFieldDefinition::create('integer')
      ->setLabel(new TranslatableMarkup('Rating'))
      ->setSetting('min', 1)
      ->setSetting('max', 5);

    $fields['color'] = BaseFieldDefinition::create('list_string')
      ->setLabel(new TranslatableMarkup('Color'))
      ->setSetting('allowed_values', ['red' => 'Red', 'green' => 'Green']);

    // No core field type adds these constraints to its columns.
    $fields['code'] = BaseFieldDefinition::create('string')
      ->setLabel(new TranslatableMarkup('Code'))
      ->setDescription(new TranslatableMarkup('Two capital letters.'))
      ->setSetting('max_length', 2)
      ->addPropertyConstraints('value', [
        'Regex' => ['pattern' => '/^[A-Z]{2}$/'],
        'Choice' => ['choices' => ['AB', 'CD']],
        'IdenticalTo' => ['value' => 'AB'],
        'Count' => ['min' => 1, 'max' => 1],
      ]);

    return $fields;
  }

}
