<?php

declare(strict_types=1);

/**
 * Shared by the registry generators in tools/: parses an OpenMage source tree
 * (app/code/core, lib/Varien, lib/Mage) into a class map.
 */

use PhpParser\Node\Stmt\Class_;
use PhpParser\Node\Stmt\ClassLike;
use PhpParser\Node\Stmt\Interface_;
use PhpParser\Node\Stmt\Trait_;
use PhpParser\Node\Stmt\TraitUse;
use PhpParser\NodeFinder;
use PhpParser\ParserFactory;

require_once __DIR__ . '/../vendor/autoload.php';

/**
 * @return array<string, array{name: string, parent: ?string, traits: list<string>, methods: array<string, array{name: string, visibility: string, deprecated: ?string}>, isTrait: bool, isInterface: bool, isEmpty: bool, file: string}>
 */
function collectClasses(string $root): array
{
    // Old releases contain syntax the newest grammar rejects (e.g. $str{0}),
    // so files that fail with the newest grammar are retried with PHP 7.4.
    $parsers = [
        (new ParserFactory())->createForNewestSupportedVersion(),
        (new ParserFactory())->createForVersion(PhpParser\PhpVersion::fromString('7.4')),
    ];
    $finder = new NodeFinder();
    $classes = [];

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

            /** @var ClassLike $classLike */
            foreach ($finder->findInstanceOf($ast, ClassLike::class) as $classLike) {
                if ($classLike->name === null) {
                    continue;
                }

                $parent = $classLike instanceof Class_ && $classLike->extends !== null ? $classLike->extends->toString() : null;
                $traits = [];
                foreach ($classLike->stmts as $stmt) {
                    if ($stmt instanceof TraitUse) {
                        foreach ($stmt->traits as $trait) {
                            $traits[] = ltrim($trait->toString(), '\\');
                        }
                    }
                }

                $methods = [];
                foreach ($classLike->getMethods() as $method) {
                    // Magic methods are not called by name from module code.
                    if ($method->isPrivate() || $method->isMagic()) {
                        continue;
                    }

                    $deprecated = null;
                    $doc = $method->getDocComment()?->getText() ?? '';
                    if (preg_match('/@deprecated\s*([^\n*]*)/', $doc, $m) === 1) {
                        $deprecated = trim($m[1]);
                    }

                    $methods[strtolower($method->name->toString())] = [
                        'name' => $method->name->toString(),
                        'visibility' => $method->isPublic() ? 'public' : 'protected',
                        'deprecated' => $deprecated,
                    ];
                }

                $classes[strtolower($classLike->name->toString())] = [
                    'name' => $classLike->name->toString(),
                    'parent' => $parent === null ? null : ltrim($parent, '\\'),
                    'traits' => $traits,
                    'methods' => $methods,
                    'isTrait' => $classLike instanceof Trait_,
                    'isInterface' => $classLike instanceof Interface_,
                    'isEmpty' => $classLike->stmts === [],
                    'file' => substr($file->getPathname(), strlen(rtrim($root, '/')) + 1),
                ];
            }
        }
    }

    return $classes;
}
