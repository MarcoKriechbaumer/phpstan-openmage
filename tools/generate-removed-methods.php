<?php

declare(strict_types=1);

/**
 * Generates the removedMethods registry (config/removed-methods.neon) from two
 * OpenMage source trees, e.g. checkouts of v19.4.0 and v20.18.0.
 *
 * Usage:
 *   php tools/generate-removed-methods.php <old-root> <new-root> <old-version> <new-version>
 *
 * A method counts as removed when
 *   - its class exists in both trees (whole-class removals are the job of
 *     removedClasses / openmage.removedClass),
 *   - it was public or protected in the old tree, and
 *   - neither the class nor any ancestor or used trait declares it in the new
 *     tree, so a move to a parent class or trait does not count, and
 *   - no subclass declares it in the new tree either. A method moved down the
 *     hierarchy (Varien_Object::getOrigData() -> Mage_Core_Model_Abstract)
 *     still works on most values typed as the base class, because at runtime
 *     they hold the subclass (e.g. $event->getDataObject()), so reporting it
 *     would mostly produce false positives.
 * Classes whose ancestry cannot be fully resolved inside the new tree (e.g. a
 * parent that lives in a Composer dependency) are skipped instead of guessed.
 *
 * Every note names the release that removed the method ("Removed in X.", or
 * "Removed in X, was deprecated: <text>"). This script compares two trees, so
 * it can only tell that the method is gone in <new-version>: with the existing
 * registry (optional fifth argument) an entry that already has a "Removed in X"
 * note keeps it, every other entry is labelled <new-version>.
 * tools/update-registries.sh runs it once per release, so the label is the
 * first release that no longer has the method. Methods that are back in
 * <new-version> are not in the output.
 *
 * Scanned directories: app/code/core, lib/Varien, lib/Mage.
 * Output is the neon file on stdout.
 */

use Nette\Neon\Neon;

require __DIR__ . '/collect-classes.php';

if ($argc !== 5 && $argc !== 6) {
    fwrite(STDERR, "Usage: php {$argv[0]} <old-root> <new-root> <old-version> <new-version> [<existing-registry>]\n");
    exit(1);
}

[, $oldRoot, $newRoot, $oldVersion, $newVersion] = $argv;
$existingFile = $argv[5] ?? null;

$existingNotes = [];
if ($existingFile !== null) {
    $existing = file_get_contents($existingFile);
    if ($existing === false) {
        fwrite(STDERR, "Cannot read existing registry {$existingFile}\n");
        exit(1);
    }

    $decoded = Neon::decode($existing);
    $registry = is_array($decoded) ? ($decoded['parameters']['openmage']['removedMethods'] ?? []) : [];
    foreach (is_array($registry) ? $registry : [] as $method => $note) {
        if (is_string($note) && preg_match('/^Removed in \d+(?:\.\d+)+/', $note) === 1) {
            $existingNotes[(string) $method] = $note;
        }
    }
}

/**
 * Returns null when the hierarchy leaves the scanned tree (unknown parent or trait).
 *
 * @param array<string, mixed> $classes
 * @return array<array-key, true>|null lower-cased method names available on the class
 */
function availableMethods(string $className, array $classes, int $depth = 0): ?array
{
    $key = strtolower($className);
    if ($depth > 50 || !isset($classes[$key])) {
        return null;
    }

    $available = array_fill_keys(array_keys($classes[$key]['methods']), true);

    foreach ([...$classes[$key]['traits'], ...($classes[$key]['parent'] === null ? [] : [$classes[$key]['parent']])] as $related) {
        $inherited = availableMethods($related, $classes, $depth + 1);
        if ($inherited === null) {
            return null;
        }
        $available += $inherited;
    }

    return $available;
}

/**
 * Lower-cased method names declared by any subclass, keyed by lower-cased
 * ancestor class name.
 *
 * @param array<string, mixed> $classes
 * @return array<string, array<string, true>>
 */
function descendantMethods(array $classes): array
{
    $result = [];
    foreach ($classes as $class) {
        $own = array_fill_keys(array_keys($class['methods']), true);
        $parent = $class['parent'];
        for ($depth = 0; $parent !== null && $depth <= 50; $depth++) {
            $parentKey = strtolower($parent);
            $result[$parentKey] = ($result[$parentKey] ?? []) + $own;
            $parent = $classes[$parentKey]['parent'] ?? null;
        }
    }

    return $result;
}

$old = collectClasses($oldRoot);
$new = collectClasses($newRoot);
$movedDown = descendantMethods($new);

$entries = [];
$skipped = 0;
foreach ($old as $key => $oldClass) {
    if (!isset($new[$key]) || $oldClass['isTrait'] || $oldClass['isInterface']) {
        continue;
    }

    $available = availableMethods($new[$key]['name'], $new);
    if ($available === null) {
        $skipped++;
        continue;
    }

    foreach ($oldClass['methods'] as $methodKey => $method) {
        if (isset($available[$methodKey]) || isset($movedDown[$key][$methodKey])) {
            continue;
        }

        $note = sprintf('Removed in %s.', $newVersion);
        if ($method['deprecated'] !== null && $method['deprecated'] !== '') {
            $note = sprintf('Removed in %s, was deprecated: %s.', $newVersion, rtrim($method['deprecated'], '.'));
        }

        $name = $new[$key]['name'] . '::' . $method['name'];
        $entries[$name] = $existingNotes[$name] ?? $note;
    }
}

ksort($entries, SORT_STRING | SORT_FLAG_CASE);

fwrite(STDERR, sprintf(
    "%d methods removed between %s and %s, %d classes skipped (hierarchy leaves the scanned tree)\n",
    count($entries),
    $oldVersion,
    $newVersion,
    $skipped
));

$out = "parameters:\n    openmage:\n        removedMethods:\n";
foreach ($entries as $method => $note) {
    $out .= sprintf("            '%s': '%s'\n", $method, str_replace("'", "''", $note));
}

echo $out;
