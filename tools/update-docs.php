<?php

declare(strict_types=1);

/**
 * Brings README.md and CHANGELOG.md in line with registries that
 * tools/update-registries.sh just regenerated.
 *
 * Usage:
 *   php tools/update-docs.php <old-version> <new-version> <old-registry-dir>
 *
 * <old-registry-dir> holds removed-classes.neon, removed-methods.neon and
 * removed-events.neon as they were before the update; the current ones are
 * read from config/.
 *
 * README.md: every mention of <old-version> becomes <new-version>, except
 * "removed in <old-version>", which is a fact about that release. The class
 * and method counts are replaced where they stand before "classes",
 * "methods" or "entries" (also across a line break).
 *
 * CHANGELOG.md: one entry under [Unreleased] / "### Changed" (created if
 * missing) that names the new entries, up to ten per registry.
 */

use Nette\Neon\Neon;

require __DIR__ . '/../vendor/autoload.php';

if ($argc !== 4) {
    fwrite(STDERR, "Usage: php {$argv[0]} <old-version> <new-version> <old-registry-dir>\n");
    exit(1);
}

[, $oldVersion, $newVersion, $oldDir] = $argv;
$root = dirname(__DIR__);

$registries = [
    'classes' => ['file' => 'removed-classes.neon', 'key' => 'removedClasses'],
    'methods' => ['file' => 'removed-methods.neon', 'key' => 'removedMethods'],
    'events' => ['file' => 'removed-events.neon', 'key' => 'removedEvents'],
];

/** @return list<string> */
function entries(string $file, string $key): array
{
    $data = Neon::decodeFile($file);

    return array_map('strval', array_keys($data['parameters']['openmage'][$key] ?? []));
}

$changes = [];
foreach ($registries as $kind => $registry) {
    $old = entries("$oldDir/{$registry['file']}", $registry['key']);
    $new = entries("$root/config/{$registry['file']}", $registry['key']);
    $changes[$kind] = [
        'oldCount' => count($old),
        'newCount' => count($new),
        'added' => array_values(array_diff($new, $old)),
        'dropped' => array_values(array_diff($old, $new)),
    ];
}

// README.md
$readmeFile = "$root/README.md";
$readme = file_get_contents($readmeFile);

if ($oldVersion !== $newVersion) {
    $readme = preg_replace(
        '/(?<![\d.])(?<!removed in )' . preg_quote($oldVersion, '/') . '(?!\.?\d)/i',
        $newVersion,
        $readme,
    );
}

// "entries" is shared by both kinds, so equal old counts would be ambiguous.
$countWords = ['classes' => 'classes', 'methods' => 'methods'];
if ($changes['classes']['oldCount'] === $changes['methods']['oldCount']
    && $changes['classes']['newCount'] !== $changes['methods']['newCount']) {
    fwrite(STDERR, "Classes and methods both had {$changes['classes']['oldCount']} entries, update the counts in README.md by hand.\n");
    exit(1);
}
foreach ($countWords as $kind => $word) {
    ['oldCount' => $oldCount, 'newCount' => $newCount] = $changes[$kind];
    if ($oldCount !== $newCount) {
        $readme = preg_replace(
            '/(?<![\d.])' . $oldCount . '(?=\s+(?:`[^`]+`\s+)?(?:' . $word . '|entries)\b)/',
            (string) $newCount,
            $readme,
        );
    }
}
file_put_contents($readmeFile, $readme);

// CHANGELOG.md
$parts = [];
foreach (['classes', 'methods', 'events'] as $kind) {
    $added = $changes[$kind]['added'];
    $singular = ['classes' => 'class', 'methods' => 'method', 'events' => 'event'][$kind];
    if ($added === []) {
        continue;
    }
    $label = count($added) === 1 ? "one new removed $singular" : count($added) . " new removed $kind";
    if (count($added) <= 10) {
        $label .= ' (' . implode(', ', array_map(static fn (string $e): string => "`$e`", $added)) . ')';
    }
    $parts[] = $label;
}
foreach (['classes', 'methods', 'events'] as $kind) {
    if ($changes[$kind]['dropped'] !== []) {
        $parts[] = count($changes[$kind]['dropped']) . " $kind dropped (back in $newVersion)";
    }
}
$totals = "{$changes['classes']['newCount']} classes, {$changes['methods']['newCount']} methods and "
    . "{$changes['events']['newCount']} events in total";
$text = "Registries updated to OpenMage $newVersion: "
    . ($parts === [] ? 'no new entries' : implode('; ', $parts))
    . ". $totals.";
$entry = '- ' . str_replace("\n", "\n  ", wordwrap($text, 74, "\n", false)) . "\n";

$changelogFile = "$root/CHANGELOG.md";
$changelog = file_get_contents($changelogFile);
if (!preg_match('/^## \[Unreleased\]\n/m', $changelog, $m, PREG_OFFSET_CAPTURE)) {
    fwrite(STDERR, "No [Unreleased] section in CHANGELOG.md.\n");
    exit(1);
}
$start = $m[0][1] + strlen($m[0][0]);
$end = preg_match('/^## /m', $changelog, $n, PREG_OFFSET_CAPTURE, $start) ? $n[0][1] : strlen($changelog);
$section = substr($changelog, $start, $end - $start);

if (preg_match('/^### Changed\n/m', $section, $c, PREG_OFFSET_CAPTURE)) {
    // Append after the last line of the "Changed" list.
    $listStart = $c[0][1] + strlen($c[0][0]);
    $listEnd = preg_match('/^(?:### |\n)/m', $section, $e, PREG_OFFSET_CAPTURE, $listStart) ? $e[0][1] : strlen($section);
    $section = substr($section, 0, $listEnd) . $entry . substr($section, $listEnd);
} else {
    // Keep a Changelog order: Added, Changed, Deprecated, Removed, Fixed, Security.
    $at = preg_match('/^### (?:Deprecated|Removed|Fixed|Security)\n/m', $section, $h, PREG_OFFSET_CAPTURE)
        ? $h[0][1]
        : strlen(rtrim($section, "\n")) + 1;
    $section = substr($section, 0, $at) . "\n### Changed\n" . $entry . "\n" . substr($section, $at);
    $section = "\n" . trim(preg_replace('/\n{3,}/', "\n\n", $section), "\n") . "\n\n";
}
file_put_contents($changelogFile, substr($changelog, 0, $start) . $section . substr($changelog, $end));
