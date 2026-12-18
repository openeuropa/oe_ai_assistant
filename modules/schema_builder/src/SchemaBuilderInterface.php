<?php

declare(strict_types=1);

namespace Drupal\schema_builder;

use Drupal\schema_builder\Schema\BundleNode;

/**
 * Describes a content entity bundle as a JSON Schema.
 */
interface SchemaBuilderInterface {

  /**
   * Builds the JSON Schema of one bundle.
   *
   * @param string $entityTypeId
   *   The entity type ID.
   * @param string $bundle
   *   The bundle machine name.
   * @param array $parameters
   *   Passed unchanged to every context, including the contexts of a
   *   referenced bundle.
   *
   * @return array
   *   The JSON Schema, or an empty array when the bundle is already being
   *   walked.
   */
  public function get(string $entityTypeId, string $bundle, array $parameters = []): array;

  /**
   * Builds the node of one bundle.
   *
   * @param string $entityTypeId
   *   The entity type ID.
   * @param string $bundle
   *   The bundle machine name.
   * @param array $parameters
   *   Passed unchanged to every context, including the contexts of a
   *   referenced bundle.
   *
   * @return \Drupal\schema_builder\Schema\BundleNode|null
   *   The node, or NULL when the bundle is already being walked.
   */
  public function bundle(string $entityTypeId, string $bundle, array $parameters = []): ?BundleNode;

}
