<?php

declare(strict_types=1);

namespace Drupal\schema_builder\Plugin;

use Drupal\Core\Plugin\DefaultPluginManager;
use Drupal\schema_builder\Context\FieldContext;

/**
 * Base class for the plugin managers of the schema builders.
 *
 * @template T of object
 */
abstract class SchemaBuilderManagerBase extends DefaultPluginManager {

  /**
   * The builders that were already created, keyed by plugin ID.
   *
   * @var array<string, T>
   */
  private array $builders = [];

  /**
   * Returns the builders that run in a context, in the order they run.
   *
   * @param \Drupal\schema_builder\Context\FieldContext $context
   *   The context to match.
   *
   * @return list<T>
   *   The builders, from the lightest to the heaviest. Builders with the same
   *   weight are in the order of their IDs.
   */
  public function getBuilders(FieldContext $context): array {
    $builders = [];
    foreach ($this->getDefinitions() as $id => $definition) {
      if ($this->matches($definition, $context)) {
        $builders[] = $this->builders[$id] ??= $this->createInstance($id);
      }
    }

    return $builders;
  }

  /**
   * Returns the option classes the builders declare in "requires" and "uses".
   *
   * @return list<class-string>
   *   The class names. A class that several builders declare can occur more
   *   than once.
   */
  public function getOptionClasses(): array {
    $classes = [];
    foreach ($this->getDefinitions() as $definition) {
      array_push($classes, ...(array) $definition['requires'], ...(array) $definition['uses']);
    }

    return $classes;
  }

  /**
   * {@inheritdoc}
   */
  #[\Override]
  public function clearCachedDefinitions(): void {
    parent::clearCachedDefinitions();
    $this->builders = [];
  }

  /**
   * {@inheritdoc}
   */
  #[\Override]
  protected function findDefinitions(): array {
    $definitions = parent::findDefinitions();
    ksort($definitions);
    uasort($definitions, static fn (array $a, array $b): int => $a['weight'] <=> $b['weight']);

    return $definitions;
  }

  /**
   * Checks whether a builder runs in a context.
   *
   * @param array $definition
   *   The plugin definition of the builder.
   * @param \Drupal\schema_builder\Context\FieldContext $context
   *   The context to match.
   *
   * @return bool
   *   TRUE when every property the definition declares matches.
   */
  protected function matches(array $definition, FieldContext $context): bool {
    return $this->accepts($definition['entity_type'], $context->entityTypeId)
      && $this->accepts($definition['bundle'], $context->bundle)
      && $this->accepts($definition['field_name'], $context->fieldDefinition->getName())
      && $this->accepts($definition['field_type'], $context->fieldDefinition->getType())
      && $this->hasConstraint($definition, $context)
      && $this->hasRequiredOptions($definition, $context);
  }

  /**
   * Checks whether a declared value matches the value in the context.
   *
   * @param string|array|null $declared
   *   One value or a list of them, or NULL for any.
   * @param string $actual
   *   The value in the context.
   *
   * @return bool
   *   TRUE when the values match.
   */
  protected function accepts(string|array|null $declared, string $actual): bool {
    return $declared === NULL || in_array($actual, (array) $declared, TRUE);
  }

  /**
   * Checks whether the level has one of the declared constraints.
   *
   * @param array $definition
   *   The plugin definition of the builder.
   * @param \Drupal\schema_builder\Context\FieldContext $context
   *   The context with the constraints.
   *
   * @return bool
   *   TRUE when there is one, or when the definition declares none.
   */
  private function hasConstraint(array $definition, FieldContext $context): bool {
    return $definition['constraint'] === NULL
      || array_intersect((array) $definition['constraint'], array_keys($context->constraints)) !== [];
  }

  /**
   * Checks whether the caller passed every required option.
   *
   * @param array $definition
   *   The plugin definition of the builder.
   * @param \Drupal\schema_builder\Context\FieldContext $context
   *   The context with the options.
   *
   * @return bool
   *   TRUE when no required option is missing.
   */
  private function hasRequiredOptions(array $definition, FieldContext $context): bool {
    foreach ((array) $definition['requires'] as $class) {
      if (!$context->options->has($class)) {
        return FALSE;
      }
    }

    return TRUE;
  }

}
