<?php

declare(strict_types=1);

namespace CoreCommerce\PHPStanOpenMage\Rules;

use PhpParser\Node;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Identifier;
use PHPStan\Analyser\Scope;
use PHPStan\Reflection\ReflectionProvider;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;

/**
 * Flags calls to methods that were removed from OpenMage core classes, as
 * recorded in config/removed-methods.neon (key "Class::method").
 *
 * A call is reported when the receiver type names a class that
 * - is reflectable, is (or extends) the registry class, and does NOT have
 *   the method any more. The hasMethod() check matters: some methods were
 *   moved down the hierarchy rather than removed (Varien_Object::getOrigData()
 *   now lives in Mage_Core_Model_Abstract), so a model receiver is fine while
 *   a plain Varien_Object receiver is not.
 * - is not reflectable (core not on the analysis path) but is exactly the
 *   registry class by name, e.g. from a @var annotation.
 *
 * A method the receiver still has is reported only when the installed core
 * declares it on the registry class itself (app/code/core, lib/Varien,
 * lib/Mage): the core is older than the release that removed it, so the call
 * breaks on upgrade. A local override or a subclass that declares it keeps
 * the call working.
 *
 * Receivers typed as mixed or as an unrelated class are never reported. That
 * keeps the rule free of name-only guesses, at the cost of missing calls on
 * untyped Mage::getModel() results unless a type extension resolves them.
 *
 * @implements Rule<MethodCall>
 */
final class RemovedMethodRule implements Rule
{
    /**
     * lower-cased method name => list of [registry class, registry method, note]
     *
     * @var array<string, list<array{string, string, string}>>
     */
    private array $byMethod = [];

    /**
     * @param array<string, string> $removedMethods "Class::method" => note
     */
    public function __construct(
        array $removedMethods,
        private ReflectionProvider $reflectionProvider,
    ) {
        foreach ($removedMethods as $key => $note) {
            [$className, $methodName] = explode('::', $key, 2) + [1 => ''];
            if ($methodName === '') {
                continue;
            }

            $this->byMethod[strtolower($methodName)][] = [$className, $methodName, $note];
        }
    }

    public function getNodeType(): string
    {
        return MethodCall::class;
    }

    public function processNode(Node $node, Scope $scope): array
    {
        if ($this->byMethod === [] || !$node->name instanceof Identifier) {
            return [];
        }

        $candidates = $this->byMethod[strtolower($node->name->toString())] ?? [];
        if ($candidates === []) {
            return [];
        }

        $errors = [];
        foreach ($scope->getType($node->var)->getObjectClassNames() as $receiverClass) {
            foreach ($candidates as [$removedClass, $removedMethod, $note]) {
                if (!$this->isAffected($receiverClass, $removedClass, $removedMethod)) {
                    continue;
                }

                $errors[] = RuleErrorBuilder::message(sprintf(
                    'Method %s::%s() was removed from OpenMage core. %s',
                    $removedClass,
                    $removedMethod,
                    $note
                ))
                    ->identifier('openmage.removedMethod')
                    ->line($node->name->getStartLine())
                    ->build();

                // One finding per call is enough, even if several registry
                // entries (parent and child class) match the same receiver.
                return $errors;
            }
        }

        return $errors;
    }

    private function isAffected(string $receiverClass, string $removedClass, string $removedMethod): bool
    {
        if (!$this->reflectionProvider->hasClass($receiverClass)) {
            return strcasecmp($receiverClass, $removedClass) === 0;
        }

        $reflection = $this->reflectionProvider->getClass($receiverClass);
        if ($reflection->hasMethod($removedMethod)) {
            // Still there: fine, unless the installed core itself still
            // declares it on the registry class, which an upgrade removes.
            if (!$reflection->hasNativeMethod($removedMethod)) {
                return false;
            }

            $declaring = $reflection->getNativeMethod($removedMethod)->getDeclaringClass();

            return strcasecmp($declaring->getName(), $removedClass) === 0 && CoreFile::isCore($declaring->getFileName());
        }

        if (strcasecmp($reflection->getName(), $removedClass) === 0) {
            return true;
        }

        foreach ($reflection->getParentClassesNames() as $parentName) {
            if (strcasecmp($parentName, $removedClass) === 0) {
                return true;
            }
        }

        return false;
    }
}
