<?php

declare(strict_types=1);

namespace CoreCommerce\PHPStanOpenMage\Report;

/**
 * Compares the current report rows with the findings.csv of an earlier run.
 *
 * Findings match by rule, file and trimmed code line, not by line number:
 * edits elsewhere in a file shift line numbers without changing anything.
 * Several identical findings in one file are counted, not merged. The group
 * is not part of the match, so a finding whose module was switched off is
 * not reported as gone.
 */
final class Comparison
{
    /**
     * @param list<array<string, string>> $new
     * @param array<int, true> $newIndexes indexes of the new rows in the compared list
     * @param list<array<string, string>> $gone
     * @param array<string, int> $delta per rule: new minus gone
     */
    private function __construct(
        public readonly array $new,
        public readonly array $newIndexes,
        public readonly array $gone,
        public readonly array $delta,
        public readonly bool $openMageOnly,
    ) {
    }

    /**
     * @param list<array<string, string>> $current
     * @param list<array<string, string>> $baseline rows of an earlier findings.csv
     */
    public static function compare(array $current, array $baseline): self
    {
        // A baseline without the group column only held openmage.* findings:
        // compare only those, so generic findings are not all listed as new.
        $openMageOnly = $baseline !== [] && !array_key_exists('group', $baseline[0]);

        $remaining = [];
        foreach ($baseline as $row) {
            $remaining[self::key($row)][] = $row;
        }

        $new = [];
        $newIndexes = [];
        foreach ($current as $index => $row) {
            if ($openMageOnly && !str_starts_with($row['rule'], 'openmage.')) {
                continue;
            }

            $key = self::key($row);
            if (($remaining[$key] ?? []) !== []) {
                array_pop($remaining[$key]);
            } else {
                $new[] = $row;
                $newIndexes[$index] = true;
            }
        }

        $gone = $remaining === [] ? [] : array_merge(...array_values($remaining));

        $delta = [];
        foreach ($new as $row) {
            $delta[$row['rule']] = ($delta[$row['rule']] ?? 0) + 1;
        }
        foreach ($gone as $row) {
            $delta[$row['rule']] = ($delta[$row['rule']] ?? 0) - 1;
        }

        return new self($new, $newIndexes, $gone, $delta, $openMageOnly);
    }

    /**
     * @param array<string, string> $row
     */
    public static function key(array $row): string
    {
        return ($row['rule'] ?? '') . "\0" . preg_replace('/:\d+$/', '', $row['location'] ?? '') . "\0" . trim($row['code'] ?? '');
    }
}
