<?php

declare(strict_types=1);

namespace CoreCommerce\PHPStanOpenMage\Report;

/**
 * The overview printed on the terminal: findings per category and rule with
 * the vendors that have the most of them, and after a --baseline what is
 * new and gone. Colours only when $colour is true (a terminal without
 * NO_COLOR).
 */
final class TerminalSummary
{
    private const COLOURS = [
        'security' => '1;31',
        'fatal' => '1;33',
        'bug' => '1;35',
        'performance' => '33',
        'architecture' => '1;37',
    ];

    private const LISTED_PER_RULE = 5;

    /**
     * @param list<array<string, string>> $rows
     * @param list<string> $inactiveModules
     */
    public static function render(
        string $title,
        string $generated,
        array $rows,
        array $inactiveModules,
        ?Comparison $comparison,
        ?string $baselineName,
        bool $listAll,
        bool $colour,
        ?string $installedVersion = null,
    ): string {
        $paint = static fn (string $text, string $code): string => $colour ? "\033[{$code}m{$text}\033[0m" : $text;
        $shortRule = static fn (string $rule): string => (string) preg_replace('/^openmage\./', '', $rule);
        $active = array_values(array_filter($rows, static fn (array $row): bool => $row['group'] !== ReportBuilder::GROUP_INACTIVE));
        $inactive = count($rows) - count($active);

        $out = "\n" . $paint($title, '1') . $paint('  ' . $generated, '2') . "\n";
        $out .= $paint(sprintf('  %-32s%7s%s  %s', '', 'total', $comparison !== null ? sprintf('%10s', 'new-gone') : '', 'most findings'), '2') . "\n";

        $ruleRank = array_flip(ReportBuilder::RULE_ORDER);
        foreach (ReportBuilder::CATEGORIES as $category) {
            $byRule = [];
            foreach ($active as $row) {
                if ($row['category'] === $category) {
                    $byRule[$row['rule']][$row['owner']] = ($byRule[$row['rule']][$row['owner']] ?? 0) + 1;
                }
            }

            // Rules whose last finding is gone still get their line.
            foreach (array_keys($comparison->delta ?? []) as $rule) {
                if (ReportBuilder::category($rule) === $category && !isset($byRule[$rule])) {
                    $byRule[$rule] = [];
                }
            }

            if ($byRule === []) {
                continue;
            }

            uksort($byRule, static fn ($a, $b): int => [$ruleRank[$a] ?? 99, (string) $a] <=> [$ruleRank[$b] ?? 99, (string) $b]);
            $out .= $paint(strtoupper($category), self::COLOURS[$category]) . "\n";
            foreach ($byRule as $rule => $byOwner) {
                $rule = (string) $rule;
                arsort($byOwner);
                $line = sprintf('  %-32s', $shortRule($rule)) . $paint(sprintf('%7d', array_sum($byOwner)), '1');
                if ($comparison !== null) {
                    if ($comparison->openMageOnly && !str_starts_with($rule, 'openmage.')) {
                        $line .= str_repeat(' ', 10);
                    } else {
                        $diff = $comparison->delta[$rule] ?? 0;
                        $line .= $diff === 0 ? $paint(sprintf('%10s', '='), '2') : $paint(sprintf('%+10d', $diff), $diff > 0 ? '31' : '32');
                    }
                }

                $top = array_slice($byOwner, 0, 3, true);
                $owners = implode(', ', array_map(static fn ($owner, int $n): string => "$owner $n", array_keys($top), $top));
                $more = count($byOwner) - count($top);
                $line .= '  ' . $owners . ($more > 0 ? $paint(" +$more more", '2') : '');
                $out .= $line . "\n";
            }
        }

        if ($inactive > 0) {
            $out .= $paint(sprintf('  + %d findings in %d inactive modules, not counted', $inactive, count($inactiveModules)), '2') . "\n";
        }

        $upgrade = count(array_filter($active, static fn (array $row): bool => ($row['upgrade'] ?? '') !== ''));
        if ($upgrade > 0) {
            $out .= $paint(sprintf(
                '  %d of them only break on upgrade, the installed OpenMage %s still has what they use ("Only on upgrade" in report.html)',
                $upgrade,
                $installedVersion,
            ), '2') . "\n";
        }

        if ($comparison !== null) {
            $out .= "\n" . $paint('Compared with ' . $baselineName, '1') . ': '
                . $paint(count($comparison->new) . ' new', $comparison->new !== [] ? '31' : '2') . ', '
                . $paint(count($comparison->gone) . ' gone', $comparison->gone !== [] ? '32' : '2')
                . ($comparison->openMageOnly ? $paint('  (openmage.* only, the baseline has no other findings)', '2') : '') . "\n";

            foreach ([[$comparison->new, '+', '31'], [$comparison->gone, '-', '32']] as [$list, $sign, $code]) {
                usort($list, ReportWriter::sorter($list));
                $byRule = [];
                foreach ($list as $row) {
                    $byRule[$row['rule']][] = $row;
                }

                foreach ($byRule as $rule => $ruleRows) {
                    $out .= '  ' . $paint(sprintf('%s%d %s', $sign, count($ruleRows), $shortRule((string) $rule)), $code) . "\n";
                    foreach ($listAll ? $ruleRows : array_slice($ruleRows, 0, self::LISTED_PER_RULE) as $row) {
                        $location = (string) preg_replace('#^app/code/#', '', $row['location']);
                        $out .= '      ' . $location
                            . $paint('  ' . mb_strimwidth($row['code'], 0, max(20, 110 - mb_strlen($location)), '...'), '2') . "\n";
                    }

                    if (!$listAll && count($ruleRows) > self::LISTED_PER_RULE) {
                        $out .= $paint(sprintf('      ... %d more (--all, or "only new" in report.html)', count($ruleRows) - self::LISTED_PER_RULE), '2') . "\n";
                    }
                }
            }
        }

        return $out;
    }
}
