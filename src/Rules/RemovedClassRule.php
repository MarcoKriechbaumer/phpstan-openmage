<?php

declare(strict_types=1);

namespace CoreCommerce\PHPStanOpenMage\Rules;

use PhpParser\Node;
use PhpParser\Node\ComplexType;
use PhpParser\Node\Expr;
use PhpParser\Node\FunctionLike;
use PhpParser\Node\Identifier;
use PhpParser\Node\IntersectionType;
use PhpParser\Node\Name;
use PhpParser\Node\NullableType;
use PhpParser\Node\Stmt;
use PhpParser\Node\UnionType;
use PHPStan\Analyser\Scope;
use PHPStan\Reflection\ReflectionProvider;
use PHPStan\Rules\IdentifierRuleError;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;

/**
 * Flags any reference to a class name that has been removed from OpenMage core,
 * as recorded in config/removed-classes.neon.
 *
 * PHPStan only hands statement and expression nodes to rules, never the bare
 * PhpParser\Node\Name children that hold the class names. This rule therefore
 * listens on every node and pulls the class name(s) out of the constructs that
 * can reference a class:
 *
 * - `new X`, `X::method()`, `X::CONST`, `X::$prop`, `instanceof X`
 * - `class ... extends X implements Y`, `interface ... extends X`
 * - `catch (X $e)`
 * - parameter, return and property type declarations (nullable, union and
 *   intersection types included)
 *
 * A class that PHPStan can still resolve outside OpenMage's own directories
 * is not reported: the project ships it itself, typically as a compatibility
 * shim in app/code/local (e.g. Mage_Core_Model_Mysql4_Abstract re-added after
 * the 20.17.0 upgrade), so the reference keeps working. A class that still
 * resolves from app/code/core, lib/Varien or lib/Mage is reported: the
 * installed core is older than the release that removed it, so the reference
 * breaks on upgrade (the note names that release).
 *
 * Stays inert while the registry (config/removed-classes.neon) is empty.
 *
 * @implements Rule<Node>
 */
final class RemovedClassRule implements Rule
{
    /**
     * @param array<string, string> $removedClasses class => replacement note
     */
    public function __construct(
        private array $removedClasses,
        private ReflectionProvider $reflectionProvider,
    ) {
    }

    public function getNodeType(): string
    {
        return Node::class;
    }

    public function processNode(Node $node, Scope $scope): array
    {
        if ($this->removedClasses === []) {
            return [];
        }

        $errors = [];
        foreach ($this->collectNames($node) as $name) {
            $className = $name->toString();
            if (!isset($this->removedClasses[$className]) || $this->isShipped($className)) {
                continue;
            }

            $errors[] = $this->buildError($className, $name->getStartLine());
        }

        return $errors;
    }

    /**
     * @return list<Name>
     */
    private function collectNames(Node $node): array
    {
        if ($node instanceof Expr\New_
            || $node instanceof Expr\StaticCall
            || $node instanceof Expr\ClassConstFetch
            || $node instanceof Expr\StaticPropertyFetch
            || $node instanceof Expr\Instanceof_
        ) {
            return $node->class instanceof Name ? [$node->class] : [];
        }

        if ($node instanceof Stmt\Class_) {
            $names = $node->implements;
            if ($node->extends !== null) {
                $names[] = $node->extends;
            }

            return array_values($names);
        }

        if ($node instanceof Stmt\Interface_) {
            return array_values($node->extends);
        }

        // Catch_ nodes are not handed to rules on their own, only their
        // parent TryCatch statement is.
        if ($node instanceof Stmt\TryCatch) {
            $names = [];
            foreach ($node->catches as $catch) {
                $names = [...$names, ...array_values($catch->types)];
            }

            return $names;
        }

        if ($node instanceof Stmt\Property) {
            return $this->namesFromType($node->type);
        }

        if ($node instanceof FunctionLike) {
            $names = $this->namesFromType($node->getReturnType());
            foreach ($node->getParams() as $param) {
                $names = [...$names, ...$this->namesFromType($param->type)];
            }

            return $names;
        }

        return [];
    }

    /**
     * @return list<Name>
     */
    private function namesFromType(Identifier|Name|ComplexType|null $type): array
    {
        if ($type instanceof Name) {
            return [$type];
        }

        if ($type instanceof NullableType) {
            return $this->namesFromType($type->type);
        }

        if ($type instanceof UnionType || $type instanceof IntersectionType) {
            $names = [];
            foreach ($type->types as $innerType) {
                $names = [...$names, ...$this->namesFromType($innerType)];
            }

            return $names;
        }

        return [];
    }

    /**
     * Whether the project itself provides the class, outside the core
     * directories an upgrade replaces.
     */
    private function isShipped(string $className): bool
    {
        if (!$this->reflectionProvider->hasClass($className)) {
            return false;
        }

        return !CoreFile::isCore($this->reflectionProvider->getClass($className)->getFileName());
    }

    private function buildError(string $className, int $line): IdentifierRuleError
    {
        return RuleErrorBuilder::message(sprintf(
            'Class "%s" was removed from OpenMage core. %s',
            $className,
            $this->removedClasses[$className]
        ))
            ->identifier('openmage.removedClass')
            ->line($line)
            ->build();
    }
}
