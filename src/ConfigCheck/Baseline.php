<?php

declare(strict_types=1);

namespace CoreCommerce\PHPStanOpenMage\ConfigCheck;

use RuntimeException;

/**
 * Known findings of the standalone checkers, so that CI fails only on new
 * ones. Like a PHPStan baseline, entries are matched by file (relative to the
 * Magento root), kind and value with a count, never by line number, so
 * unrelated edits above a finding do not break the match.
 */
final class Baseline
{
    /**
     * @param array<string, array{file: string, kind: string, value: string, count: int}> $entries keyed by self::key()
     */
    private function __construct(private readonly array $entries)
    {
    }

    /**
     * @param list<ConfigClassFinding> $findings
     */
    public static function fromFindings(array $findings, string $magentoRoot): self
    {
        $entries = [];
        foreach ($findings as $finding) {
            $file = self::relativePath($finding->file, $magentoRoot);
            $key = self::key($file, $finding->kind, $finding->value);
            $entries[$key] ??= ['file' => $file, 'kind' => $finding->kind, 'value' => $finding->value, 'count' => 0];
            $entries[$key]['count']++;
        }
        ksort($entries);

        return new self($entries);
    }

    public static function load(string $path): self
    {
        $json = is_file($path) ? file_get_contents($path) : false;
        if ($json === false) {
            throw new RuntimeException("Baseline file '{$path}' not found or not readable.");
        }

        $data = json_decode($json, true);
        if (!is_array($data) || !is_array($data['findings'] ?? null)) {
            throw new RuntimeException("Baseline file '{$path}' is not a valid baseline (expected {\"findings\": [...]}).");
        }

        $entries = [];
        foreach ($data['findings'] as $entry) {
            if (!is_array($entry)
                || !is_string($entry['file'] ?? null)
                || !is_string($entry['kind'] ?? null)
                || !is_string($entry['value'] ?? null)
                || !is_int($entry['count'] ?? null)
            ) {
                throw new RuntimeException("Baseline file '{$path}' has an invalid entry (expected file, kind, value, count).");
            }
            $key = self::key($entry['file'], $entry['kind'], $entry['value']);
            $entries[$key] = ['file' => $entry['file'], 'kind' => $entry['kind'], 'value' => $entry['value'], 'count' => $entry['count']];
        }

        return new self($entries);
    }

    public function write(string $path): void
    {
        $json = json_encode(['findings' => array_values($this->entries)], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        if (file_put_contents($path, $json . "\n") === false) {
            throw new RuntimeException("Could not write baseline file '{$path}'.");
        }
    }

    public function count(): int
    {
        return array_sum(array_column($this->entries, 'count'));
    }

    /**
     * Drops the findings the baseline knows. Entries that matched fewer
     * findings than their count are returned as unmatched: the code was
     * fixed, and the baseline should be regenerated so the fix stays fixed.
     *
     * @param list<ConfigClassFinding> $findings
     * @return array{list<ConfigClassFinding>, list<string>} new findings, unmatched baseline entries
     */
    public function apply(array $findings, string $magentoRoot): array
    {
        $left = array_map(static fn (array $entry): int => $entry['count'], $this->entries);
        $new = [];
        foreach ($findings as $finding) {
            $key = self::key(self::relativePath($finding->file, $magentoRoot), $finding->kind, $finding->value);
            if (($left[$key] ?? 0) > 0) {
                $left[$key]--;
                continue;
            }
            $new[] = $finding;
        }

        $unmatched = [];
        foreach ($left as $key => $count) {
            if ($count > 0) {
                $entry = $this->entries[$key];
                $unmatched[] = sprintf('%s: %s "%s" (%d of %d no longer found)', $entry['file'], $entry['kind'], $entry['value'], $count, $entry['count']);
            }
        }

        return [$new, $unmatched];
    }

    private static function key(string $file, string $kind, string $value): string
    {
        return $file . "\0" . $kind . "\0" . $value;
    }

    private static function relativePath(string $file, string $magentoRoot): string
    {
        $prefix = rtrim($magentoRoot, '/') . '/';

        return str_starts_with($file, $prefix) ? substr($file, strlen($prefix)) : $file;
    }
}
