<?php

declare(strict_types=1);

namespace Drupal\schema_builder\Trace;

/**
 * Formats a trace as text.
 */
final class TraceFormatter {

  /**
   * Returns the text of a trace, with the changes grouped by field.
   *
   * @param \Drupal\schema_builder\Trace\SchemaTrace $trace
   *   The trace.
   *
   * @return string
   *   The text. The last line names the builders that ran and changed nothing.
   */
  public function format(SchemaTrace $trace): string {
    $groups = [];
    $unchanged = [];
    $changed = [];
    foreach ($trace->getEntries() as $entry) {
      $lines = $this->lines($entry);
      if ($lines === []) {
        $unchanged[$entry->builderId] = $entry->builderId;
        continue;
      }
      $changed[$entry->builderId] = $entry->builderId;

      // Several fields can reference the same bundle. The line is the key, so
      // the same change occurs only once.
      $group = sprintf('%s:%s %s', $entry->entityTypeId, $entry->bundle, $entry->fieldName);
      $groups[$group] = ($groups[$group] ?? []) + array_combine($lines, $lines);
    }

    $text = '';
    foreach ($groups as $group => $lines) {
      $text .= $group . "\n  " . implode("\n  ", $lines) . "\n\n";
    }

    $unchanged = array_diff($unchanged, $changed);
    sort($unchanged);

    return $text . 'Builders that ran and changed nothing: ' . (implode(', ', $unchanged) ?: 'none');
  }

  /**
   * Returns one line for each change of an entry.
   *
   * @param \Drupal\schema_builder\Trace\TraceEntry $entry
   *   The entry.
   *
   * @return list<string>
   *   The lines, or an empty array when the builder changed nothing.
   */
  private function lines(TraceEntry $entry): array {
    $builder = sprintf('[%s, weight %s]', $entry->builderId, $entry->weight);
    if ($entry->fieldRemoved) {
      return ['field removed ' . $builder];
    }

    $lines = [];
    foreach ($entry->changes as $path => $change) {
      if (!array_key_exists('new', $change)) {
        $lines[] = sprintf('%s removed %s', $path, $builder);
        continue;
      }
      $line = sprintf('%s = %s %s', $path, $this->json($change['new']), $builder);
      if (array_key_exists('old', $change)) {
        $line .= sprintf(' (was %s)', $this->json($change['old']));
      }
      $lines[] = $line;
    }

    return $lines;
  }

  /**
   * Returns a value as JSON.
   *
   * @param mixed $value
   *   The value.
   *
   * @return string
   *   The JSON on one line.
   */
  private function json(mixed $value): string {
    return json_encode($value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
  }

}
