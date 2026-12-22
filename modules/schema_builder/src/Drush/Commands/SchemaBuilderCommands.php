<?php

declare(strict_types=1);

namespace Drupal\schema_builder\Drush\Commands;

use Drupal\schema_builder\SchemaBuilderInterface;
use Drupal\schema_builder\Trace\SchemaTrace;
use Drupal\schema_builder\Trace\TraceFormatter;
use Drush\Attributes as CLI;
use Drush\Commands\AutowireTrait;
use Drush\Commands\DrushCommands;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Prints the schema of a bundle so it can be read.
 */
final class SchemaBuilderCommands extends DrushCommands {

  use AutowireTrait;

  public function __construct(
    private readonly SchemaBuilderInterface $schemaBuilder,
  ) {
    parent::__construct();
  }

  /**
   * Prints the JSON Schema of one entity bundle.
   *
   * @param string $bundle
   *   The bundle machine name.
   * @param array $options
   *   The command options.
   */
  #[CLI\Command(name: 'schema-builder:dump', aliases: ['sad'])]
  #[CLI\Argument(name: 'bundle', description: 'The bundle machine name, such as oe_news.')]
  #[CLI\Option(name: 'entity-type', description: 'The entity type ID.')]
  #[CLI\Option(name: 'out', description: 'A file to write to instead of printing.')]
  #[CLI\Option(name: 'trace', description: 'Print what each builder changed instead of the schema.')]
  #[CLI\Usage(name: 'drush schema-builder:dump oe_news', description: 'Print the schema.')]
  #[CLI\Usage(name: 'drush schema-builder:dump oe_news --out=/tmp/oe_news.json', description: 'Write the schema to a file.')]
  #[CLI\Usage(name: 'drush schema-builder:dump oe_news --trace', description: 'Print which builder set each keyword.')]
  public function dump(string $bundle, array $options = ['entity-type' => 'node', 'out' => NULL, 'trace' => FALSE]): void {
    $trace = $options['trace'] ? new SchemaTrace() : NULL;
    $schema = $this->schemaBuilder->get($options['entity-type'], $bundle, array_filter([$trace]));
    $text = $trace === NULL
      ? json_encode($schema, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR)
      : (new TraceFormatter())->format($trace);

    if ($options['out'] === NULL) {
      $this->output()->writeln($text, OutputInterface::OUTPUT_RAW);
      return;
    }

    file_put_contents($options['out'], $text);
    $this->logger()->success(dt('Wrote @bytes bytes to @path.', [
      '@bytes' => strlen($text),
      '@path' => $options['out'],
    ]));
  }

}
