<?php

declare(strict_types=1);

/**
 * Finds classes and interfaces that exist in the old OpenMage tree but not in
 * the new one and prints them as removedClasses entries, in the format of
 * config/removed-classes.neon. Only entry lines are printed, so they can be
 * appended to the registry.
 *
 * Usage:
 *   php tools/generate-removed-classes.php <old-root> <new-root> <new-version> [existing-registry.neon] [--absent-in=<root>]
 *
 * Meant for two adjacent releases: <new-version> labels every entry
 * ("Removed in <new-version>."). tools/update-registries.sh walks release by
 * release. --absent-in (the final target tree) drops classes that a later
 * release added back.
 *
 * Zend_* classes are skipped: the tree only held OpenMage's overrides of
 * them, and ZF1 itself still comes from shardj/zf1-future, so the class keeps
 * existing after its override is deleted.
 *
 * Classes already present in the existing registry are skipped. An empty
 * class that extended another one was a compatibility shim and gets a
 * "use <parent> directly" note; anything else only gets "Removed in X.".
 */

use Nette\Neon\Neon;

require __DIR__ . '/collect-classes.php';

$positional = [];
$absentIn = null;
foreach (array_slice($argv, 1) as $arg) {
    if (str_starts_with($arg, '--absent-in=')) {
        $absentIn = substr($arg, strlen('--absent-in='));
        continue;
    }
    $positional[] = $arg;
}

if (count($positional) < 3 || count($positional) > 4) {
    fwrite(STDERR, "Usage: php {$argv[0]} <old-root> <new-root> <new-version> [existing-registry.neon] [--absent-in=<root>]\n");
    exit(1);
}

[$oldRoot, $newRoot, $newVersion] = $positional;

$existing = [];
if (isset($positional[3])) {
    $data = Neon::decode((string) file_get_contents($positional[3]));
    $existing = array_change_key_case($data['parameters']['openmage']['removedClasses'] ?? []);
}

$old = collectClasses($oldRoot);
$new = collectClasses($newRoot);
$target = $absentIn === null ? [] : collectClasses($absentIn);

$count = 0;
foreach ($old as $key => $class) {
    if (isset($new[$key]) || isset($target[$key]) || isset($existing[$key]) || str_starts_with($key, 'zend_')) {
        continue;
    }

    $version = $newVersion;
    $note = sprintf('Removed in %s.', $version);
    if ($class['parent'] !== null && $class['isEmpty']) {
        $note = sprintf(
            'Removed in %s. Was already a compatibility shim for %s - use %s directly.',
            $version,
            $class['parent'],
            $class['parent']
        );
    }

    printf("            '%s': '%s'\n", $class['name'], $note);
    $count++;
}

fwrite(STDERR, sprintf("%d removed classes\n", $count));
