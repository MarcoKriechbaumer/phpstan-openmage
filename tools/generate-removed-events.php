<?php

declare(strict_types=1);

/**
 * Generates the removedEvents registry (config/removed-events.neon) from two
 * OpenMage source trees, e.g. checkouts of v19.4.0 and v20.19.3.
 *
 * Usage:
 *   php tools/generate-removed-events.php <old-root> <new-root> <old-version> <new-version> [<existing-registry>] [--notes=<registry>]
 *
 * OpenMage has no marker for removed events: an event is gone when no
 * dispatchEvent() call names it any more. Candidates are the event names the
 * old tree dispatches literally (a string, or a class constant holding one).
 * A candidate only counts as removed when the new tree shows no trace of it:
 *   - no dispatchEvent() call whose name, literal or taken from a class
 *     constant, equals it,
 *   - no dispatchEvent() call with a built name ('prefix_' . $x,
 *     "{$prefix}_suffix", $this->_eventPrefix . '_prepare_form') whose
 *     literal parts match it, and
 *   - no PHP string literal anywhere equal to it (an event name passed around
 *     in a variable). Setup scripts (sql/, data/) do not count: they write
 *     names to the database, they do not dispatch them.
 * Observers in core's own config.xml are no evidence: core kept observing
 * sendfriend_product after Mage_Sendfriend, which dispatched it, was removed.
 *
 * A built name is matched as a regex with every unknown part as '.*'. Only
 * $this->_eventPrefix is expanded to concrete names: the default values of the
 * _eventPrefix properties of the dispatching class and of all classes extending
 * it (they inherit the dispatch). So $this->_eventPrefix . '_prepare_form' does
 * not hide the rename of an unrelated *_prepare_form event. A class without
 * such a default falls back to '.*'. How many built names were expanded and how
 * many stayed regexes is printed to STDERR.
 *
 * Every note starts with the release that stopped dispatching the event
 * ("Removed in X."). This script compares two trees, so it can only tell that
 * the event is gone in <new-version>: with the existing registry (optional
 * fifth argument) an event that already has a generated "Removed in X." note
 * keeps it, every other event is labelled <new-version>.
 * tools/update-registries.sh runs it once per release, so the label is the
 * first release without the event. Events that are not removed any more are
 * dropped.
 *
 * Notes edited by hand are taken over as they are while the event stays
 * removed, e.g. to point to the new name of a renamed event ("Removed in
 * 20.20.0. Renamed to foo_bar_after, observe that instead."). A note counts as
 * edited when it is not one of the sentences this script writes (with whatever
 * versions and module it names, older wordings included). They are read from
 * the existing registry, or from --notes=<registry> when that is given, so a
 * run over several releases does not lose a note whose event is not removed
 * yet in the first of them.
 *
 * This errs on the side of keeping an event. Still read the result before
 * committing it.
 *
 * Scanned directories: app/code/core, lib/Varien, lib/Mage.
 * Output is the neon file on stdout.
 */

use PhpParser\Node;
use PhpParser\Node\Expr\BinaryOp\Concat;
use PhpParser\Node\Expr\ClassConstFetch;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\PropertyFetch;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Scalar\InterpolatedString;
use PhpParser\Node\Scalar\String_;
use PhpParser\Node\Stmt\ClassLike;
use PhpParser\NodeFinder;
use PhpParser\ParserFactory;

require_once __DIR__ . '/../vendor/autoload.php';

$positional = [];
$notesFile = null;
foreach (array_slice($argv, 1) as $arg) {
    if (str_starts_with($arg, '--notes=')) {
        $notesFile = substr($arg, strlen('--notes='));
        continue;
    }
    $positional[] = $arg;
}

if (count($positional) !== 4 && count($positional) !== 5) {
    fwrite(STDERR, "Usage: php {$argv[0]} <old-root> <new-root> <old-version> <new-version> [<existing-registry>] [--notes=<registry>]\n");
    exit(1);
}

[$oldRoot, $newRoot, $oldVersion, $newVersion] = $positional;
$existingFile = $positional[4] ?? null;
$notesFile ??= $existingFile;

/** Sentences written as notes (sprintf() formats). */
const NOTES = [
    'literal' => 'Removed in %s. Not dispatched by core any more.',
    'module' => 'Removed in %s. %s does not dispatch it any more.',
    'removed' => 'Removed in %s. Dispatched by %s, which is no longer part of core.',
];

/** Wordings of earlier versions of this script, still recognised as generated. */
const OLD_NOTES = [
    'Not dispatched any more in %s (was in %s).',
    '%s does not dispatch it any more in %s (did in %s).',
    'Dispatched by %s, which is no longer part of core in %s.',
];

/**
 * @return array{exact: array<string, string>, built: array<string, true>, patterns: list<string>, strings: array<string, true>, modules: array<string, true>, expanded: int, regex: int}
 *   exact: literal event name => module that dispatches it ('' outside
 *   app/code/core), built: concrete names of dispatches built with
 *   $this->_eventPrefix, patterns: regexes of the other built names, strings:
 *   string literals outside setup scripts, modules: Namespace_Module of
 *   app/code/core, expanded / regex: dispatch calls with a built name by outcome
 */
function collectEvents(string $root): array
{
    $parsers = [
        (new ParserFactory())->createForNewestSupportedVersion(),
        (new ParserFactory())->createForVersion(PhpParser\PhpVersion::fromString('7.4')),
    ];
    $finder = new NodeFinder();
    $root = rtrim($root, '/');

    $asts = [];
    $constants = [];
    $strings = [];
    $children = [];
    $prefixes = [];

    foreach (['app/code/core', 'lib/Varien', 'lib/Mage'] as $dir) {
        if (!is_dir($root . '/' . $dir)) {
            continue;
        }

        $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root . '/' . $dir, FilesystemIterator::SKIP_DOTS));
        foreach ($files as $file) {
            if ($file->getExtension() !== 'php') {
                continue;
            }

            $ast = null;
            foreach ($parsers as $parser) {
                try {
                    $ast = $parser->parse((string) file_get_contents($file->getPathname())) ?? [];
                    break;
                } catch (PhpParser\Error) {
                }
            }

            if ($ast === null) {
                fwrite(STDERR, "Skipping unparsable file {$file->getPathname()}\n");
                continue;
            }

            $relative = substr($file->getPathname(), strlen($root) + 1);
            $asts[$relative] = $ast;

            if (preg_match('#^app/code/core/[^/]+/[^/]+/(sql|data)/#', $relative) !== 1) {
                /** @var String_ $string */
                foreach ($finder->findInstanceOf($ast, String_::class) as $string) {
                    $strings[$string->value] = true;
                }
            }

            /** @var ClassLike $classLike */
            foreach ($finder->findInstanceOf($ast, ClassLike::class) as $classLike) {
                if ($classLike->name === null) {
                    continue;
                }
                $lowerName = strtolower($classLike->name->toString());
                if ($classLike instanceof Node\Stmt\Class_ && $classLike->extends !== null) {
                    $children[strtolower(ltrim($classLike->extends->toString(), '\\'))][] = $lowerName;
                }
                foreach ($classLike->getProperty('_eventPrefix')?->props ?? [] as $prop) {
                    if ($prop->name->toString() === '_eventPrefix' && $prop->default instanceof String_) {
                        $prefixes[$lowerName][] = $prop->default->value;
                    }
                }
                foreach ($classLike->getConstants() as $constStmt) {
                    foreach ($constStmt->consts as $const) {
                        if ($const->value instanceof String_) {
                            $constants[$lowerName . '::' . $const->name->toString()] = $const->value->value;
                        }
                    }
                }
            }
        }
    }

    $exact = [];
    $built = [];
    $patterns = [];
    $modules = [];
    $expanded = 0;
    $regexNames = 0;
    foreach ($asts as $relative => $ast) {
        $module = preg_match('#^app/code/core/([^/]+)/([^/]+)/#', $relative, $m) === 1 ? $m[1] . '_' . $m[2] : '';
        if ($module !== '') {
            $modules[$module] = true;
        }

        /** @var ClassLike $classLike */
        foreach ($finder->findInstanceOf($ast, ClassLike::class) as $classLike) {
            $className = $classLike->name?->toString() ?? '';

            /** @var MethodCall|StaticCall $call */
            foreach ($finder->find($classLike, static fn (Node $node): bool => ($node instanceof MethodCall || $node instanceof StaticCall)
                && $node->name instanceof Node\Identifier
                && strtolower($node->name->toString()) === 'dispatchevent') as $call) {
                $arg = $call->getArgs()[0]->value ?? null;
                if ($arg === null) {
                    continue;
                }

                $parts = eventNameParts($arg, $className, $constants);
                if (count($parts) === 1 && is_string($parts[0])) {
                    $exact[$parts[0]] ??= $module;
                    continue;
                }

                if (array_filter($parts, 'is_string') === []) {
                    continue; // dispatchEvent($name) says nothing about any name
                }

                $values = in_array(true, $parts, true) && $className !== ''
                    ? eventPrefixes(strtolower($className), $children, $prefixes)
                    : [];
                if ($values === []) {
                    $regexNames++;
                    $patterns[] = partsToRegex($parts);
                    continue;
                }

                $expanded++;
                foreach ($values as $value) {
                    $names = mergeParts(array_map(static fn (string|bool|null $part): string|bool|null => $part === true ? $value : $part, $parts));
                    if (count($names) === 1 && is_string($names[0])) {
                        $built[$names[0]] = true;
                    } else {
                        $patterns[] = partsToRegex($names);
                    }
                }
            }
        }
    }

    return [
        'exact' => $exact,
        'built' => $built,
        'patterns' => array_values(array_unique($patterns)),
        'strings' => $strings,
        'modules' => $modules,
        'expanded' => $expanded,
        'regex' => $regexNames,
    ];
}

/**
 * Default values of _eventPrefix in a class and in every class extending it.
 *
 * @param array<string, list<string>> $children lower-cased class => lower-cased direct subclasses
 * @param array<string, list<string>> $prefixes lower-cased class => _eventPrefix defaults
 * @return list<string>
 */
function eventPrefixes(string $class, array $children, array $prefixes): array
{
    $values = [];
    $todo = [$class];
    $seen = [];
    while ($todo !== []) {
        $current = array_pop($todo);
        if (isset($seen[$current])) {
            continue;
        }
        $seen[$current] = true;
        array_push($values, ...($prefixes[$current] ?? []));
        array_push($todo, ...($children[$current] ?? []));
    }

    return array_values(array_unique($values));
}

/**
 * @param list<string|true|null> $parts
 */
function partsToRegex(array $parts): string
{
    $regex = '';
    foreach ($parts as $part) {
        $regex .= is_string($part) ? preg_quote($part, '/') : '.*';
    }

    return '/^' . $regex . '$/';
}

/**
 * Splits an event name expression into literal parts (strings) and unknown
 * parts (null), merging adjacent literals and adjacent unknowns. The part
 * $this->_eventPrefix is marked as true, so it can be expanded.
 *
 * @param array<string, string> $constants lower-cased "class::CONST" => value
 * @return list<string|true|null>
 */
function eventNameParts(Node\Expr $expr, string $className, array $constants): array
{
    if ($expr instanceof String_) {
        return [$expr->value];
    }

    if ($expr instanceof PropertyFetch
        && $expr->var instanceof Variable
        && $expr->var->name === 'this'
        && $expr->name instanceof Node\Identifier
        && $expr->name->toString() === '_eventPrefix') {
        return [true];
    }

    if ($expr instanceof ClassConstFetch && $expr->class instanceof Node\Name && $expr->name instanceof Node\Identifier) {
        $class = $expr->class->toString();
        if (in_array(strtolower($class), ['self', 'static'], true)) {
            $class = $className;
        }

        return [$constants[strtolower(ltrim($class, '\\')) . '::' . $expr->name->toString()] ?? null];
    }

    $pieces = [];
    if ($expr instanceof Concat) {
        $pieces = [...eventNameParts($expr->left, $className, $constants), ...eventNameParts($expr->right, $className, $constants)];
    } elseif ($expr instanceof InterpolatedString) {
        foreach ($expr->parts as $part) {
            $pieces[] = $part instanceof Node\InterpolatedStringPart ? $part->value : null;
        }
    } else {
        return [null];
    }

    return mergeParts($pieces);
}

/**
 * Merges adjacent literals and adjacent unknowns (null).
 *
 * @param list<string|bool|null> $pieces
 * @return list<string|true|null>
 */
function mergeParts(array $pieces): array
{
    $merged = [];
    foreach ($pieces as $piece) {
        $last = array_key_last($merged);
        if ($last !== null && is_string($piece) && is_string($merged[$last])) {
            $merged[$last] .= $piece;
        } elseif ($last === null || $piece !== null || $merged[$last] !== null) {
            $merged[] = $piece;
        }
    }

    return $merged;
}

/**
 * A note this script writes, whatever versions and module it names.
 */
function isGeneratedNote(string $note): bool
{
    foreach ([...NOTES, ...OLD_NOTES] as $format) {
        if (preg_match('/^' . str_replace('%s', '[\w.]+', preg_quote($format, '/')) . '$/', $note) === 1) {
            return true;
        }
    }

    return false;
}

/**
 * Event => note of the removedEvents entries in a registry file.
 *
 * @return array<string, string>
 */
function readNotes(?string $file): array
{
    if ($file === null) {
        return [];
    }

    $contents = file_get_contents($file);
    if ($contents === false) {
        fwrite(STDERR, "Cannot read registry {$file}\n");
        exit(1);
    }

    $decoded = Nette\Neon\Neon::decode($contents);
    $entries = is_array($decoded) ? ($decoded['parameters']['openmage']['removedEvents'] ?? []) : [];
    $notes = [];
    foreach (is_array($entries) ? $entries : [] as $event => $note) {
        if (is_string($note)) {
            $notes[(string) $event] = $note;
        }
    }

    return $notes;
}

$existingNotes = readNotes($existingFile);
$handWritten = array_filter(readNotes($notesFile), static fn (string $note): bool => !isGeneratedNote($note));

$old = collectEvents($oldRoot);
$new = collectEvents($newRoot);

$removed = [];
foreach ($old['exact'] as $event => $module) {
    $event = (string) $event;
    if (isset($new['exact'][$event]) || isset($new['built'][$event]) || isset($new['strings'][$event])) {
        continue;
    }

    foreach ($new['patterns'] as $pattern) {
        if (preg_match($pattern, $event) === 1) {
            continue 2;
        }
    }

    if ($module === '') {
        $note = sprintf(NOTES['literal'], $newVersion);
    } elseif (isset($new['modules'][$module])) {
        $note = sprintf(NOTES['module'], $newVersion, $module);
    } else {
        $note = sprintf(NOTES['removed'], $newVersion, $module);
    }

    if (isset($existingNotes[$event]) && preg_match('/^Removed in \d+(?:\.\d+)+\. /', $existingNotes[$event]) === 1 && isGeneratedNote($existingNotes[$event])) {
        $note = $existingNotes[$event];
    }
    $note = $handWritten[$event] ?? $note;

    $removed[$event] = $note;
}

ksort($removed, SORT_STRING);

fwrite(STDERR, sprintf(
    "%d events removed between %s and %s (old: %d literal event names; new: %d literal, %d built, %d regex)\n"
    . "Built names in new: %d expanded via _eventPrefix, %d kept as regex\n",
    count($removed),
    $oldVersion,
    $newVersion,
    count($old['exact']),
    count($new['exact']),
    count($new['built']),
    count($new['patterns']),
    $new['expanded'],
    $new['regex']
));

$out = "parameters:\n    openmage:\n        removedEvents:\n";
foreach ($removed as $event => $note) {
    $out .= sprintf("            '%s': '%s'\n", $event, str_replace("'", "''", $note));
}

echo $out;
