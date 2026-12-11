<?php

declare(strict_types=1);

namespace CoreCommerce\PHPStanOpenMage\Report;

use RuntimeException;

/**
 * Writes the report files: findings.csv (data, the input of a later
 * --baseline), REPORT.md (plain text) and report.html (one self-contained
 * page, no external assets).
 */
final class ReportWriter
{
    public const CSV_COLUMNS = ['rule', 'owner', 'context', 'location', 'code', 'message', 'group', 'upgrade'];

    /**
     * @param list<array<string, string>> $rows
     */
    public static function writeCsv(string $file, array $rows): void
    {
        $handle = fopen($file, 'w');
        if ($handle === false) {
            throw new RuntimeException("Cannot write $file");
        }

        fputcsv($handle, self::CSV_COLUMNS, escape: '');
        foreach ($rows as $row) {
            fputcsv($handle, array_map(static fn (string $column): string => $row[$column] ?? '', self::CSV_COLUMNS), escape: '');
        }

        fclose($handle);
    }

    /**
     * @return list<array<string, string>>
     */
    public static function readCsv(string $file): array
    {
        $handle = is_file($file) ? fopen($file, 'r') : false;
        if ($handle === false) {
            throw new RuntimeException("Cannot read $file");
        }

        $header = fgetcsv($handle, escape: '');
        if (!is_array($header)) {
            fclose($handle);

            return [];
        }

        $header = array_map(static fn ($value): string => (string) $value, $header);
        $rows = [];
        while (($values = fgetcsv($handle, escape: '')) !== false) {
            if (count($values) !== count($header)) {
                continue;
            }

            $rows[] = array_combine($header, array_map(static fn ($value): string => (string) $value, $values));
        }

        fclose($handle);

        return $rows;
    }

    /**
     * @param list<array<string, string>> $rows
     * @param list<string> $inactiveModules
     */
    public static function markdown(string $title, string $generated, array $rows, array $inactiveModules): string
    {
        $md = "# $title\n\nGenerated $generated. Every finding is also in `findings.csv`; `report.html` is easier to read.\n";
        $active = array_values(array_filter($rows, static fn (array $row): bool => $row['group'] !== ReportBuilder::GROUP_INACTIVE));
        usort($active, self::sorter($active));

        $currentRule = null;
        $currentOwner = null;
        foreach ($active as $row) {
            if ($row['rule'] !== $currentRule) {
                $currentRule = $row['rule'];
                $currentOwner = null;
                $md .= "\n## `$currentRule` (" . ucfirst($row['category']) . ")\n\n" . (ReportBuilder::INTRO[$currentRule] ?? '') . "\n";
            }

            if ($row['owner'] !== $currentOwner) {
                $currentOwner = $row['owner'];
                $md .= "\n### {$currentOwner}\n\n| Location | Context | Code |\n|---|---|---|\n";
            }

            $code = str_replace(['|', '`'], ['\|', "'"], mb_strimwidth($row['code'], 0, 110, '...'));
            $context = ($row['upgrade'] ?? '') !== '' ? $row['context'] . ', breaks on upgrade to ' . $row['upgrade'] : $row['context'];
            $md .= "| `{$row['location']}` | {$context} | `{$code}` |\n";
        }

        $inactive = array_filter($rows, static fn (array $row): bool => $row['group'] === ReportBuilder::GROUP_INACTIVE);
        if ($inactive !== []) {
            $md .= "\n## Inactive modules\n\n" . count($inactive) . ' findings in modules switched off in `app/etc/modules` ('
                . implode(', ', $inactiveModules) . "), not listed above.\n";
        }

        return $md;
    }

    /**
     * @param list<array<string, string>> $rows
     * @param list<array<string, string>> $gone
     * @param array<int, true> $newIndexes
     * @param list<string> $inactiveModules
     */
    public static function html(
        string $title,
        string $generated,
        ?string $baselineName,
        array $rows,
        array $newIndexes,
        array $gone,
        array $inactiveModules,
        ?string $installedVersion = null,
    ): string {
        $htmlRows = [];
        foreach ($rows as $index => $row) {
            $htmlRows[] = $row + ['new' => isset($newIndexes[$index])];
        }

        $data = [
            'title' => $title,
            'generated' => $generated,
            'baseline' => $baselineName,
            'installedVersion' => $installedVersion,
            'rows' => $htmlRows,
            'gone' => array_map(static fn (array $row): array => $row + ['category' => ReportBuilder::category($row['rule'] ?? '')], $gone),
            'intro' => ReportBuilder::INTRO,
            'ruleOrder' => ReportBuilder::RULE_ORDER,
            'ownerOrder' => self::ownersByCount($rows),
            'inactiveModules' => $inactiveModules,
        ];

        $json = json_encode(
            $data,
            JSON_THROW_ON_ERROR | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE,
        );
        $template = (string) file_get_contents(dirname(__DIR__, 2) . '/resources/report.html');

        return str_replace('/*DATA*/null', $json, $template);
    }

    /**
     * Owners with the most findings first.
     *
     * @param list<array<string, string>> $rows
     * @return list<string>
     */
    public static function ownersByCount(array $rows): array
    {
        $counts = array_count_values(array_column($rows, 'owner'));
        uksort($counts, static fn ($a, $b): int => [$counts[$b], (string) $a] <=> [$counts[$a], (string) $b]);

        return array_map(static fn ($owner): string => (string) $owner, array_keys($counts));
    }

    /**
     * Rule order of the report, then owners with the most findings, then path.
     *
     * @param list<array<string, string>> $rows
     * @return callable(array<string, string>, array<string, string>): int
     */
    public static function sorter(array $rows): callable
    {
        $ruleRank = array_flip(ReportBuilder::RULE_ORDER);
        $ownerRank = array_flip(self::ownersByCount($rows));

        return static fn (array $a, array $b): int => [$ruleRank[$a['rule']] ?? 99, $a['rule'], $ownerRank[$a['owner']] ?? 999, $a['owner'], $a['location']]
            <=> [$ruleRank[$b['rule']] ?? 99, $b['rule'], $ownerRank[$b['owner']] ?? 999, $b['owner'], $b['location']];
    }
}
