<?php

declare(strict_types=1);

namespace CoreCommerce\PHPStanOpenMage\Rules;

use CoreCommerce\PHPStanOpenMage\Rules\Concerns\BuildsHardcodedStoreIdError;
use PhpParser\Node;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Identifier;
use PhpParser\Node\Scalar\Int_;
use PHPStan\Analyser\Scope;
use PHPStan\Rules\Rule;

/**
 * Flags a literal, non-zero integer passed as the store-scope argument of
 * instance-style Mage store-scope-aware calls, e.g. Mage::app()->getStore(3)
 * or $store->setCurrentStore(3).
 *
 * Covers instance method calls only. Mage::getStoreConfig() and
 * Mage::getStoreConfigFlag() are static shortcut calls in OpenMage, not
 * instance methods, and are covered separately by
 * HardcodedStoreIdStaticCallRule since PHPStan requires one node type per
 * Rule class. See that class and the shared BuildsHardcodedStoreIdError
 * trait for the rest of the rationale.
 *
 * @implements Rule<MethodCall>
 */
final class HardcodedStoreIdRule implements Rule
{
    use BuildsHardcodedStoreIdError;

    /**
     * Method name => zero-based argument position of the store-scope argument.
     *
     * @var array<string, int>
     */
    private const STORE_SCOPE_METHODS = [
        'getStore' => 0,
        'setCurrentStore' => 0,
    ];

    public function getNodeType(): string
    {
        return MethodCall::class;
    }

    public function processNode(Node $node, Scope $scope): array
    {
        if (!$node instanceof MethodCall || !$node->name instanceof Identifier) {
            return [];
        }

        $methodName = $node->name->toString();
        if (!isset(self::STORE_SCOPE_METHODS[$methodName])) {
            return [];
        }

        $argPosition = self::STORE_SCOPE_METHODS[$methodName];
        $args = $node->getArgs();

        if (!isset($args[$argPosition])) {
            return [];
        }

        $value = $args[$argPosition]->value;
        if (!$value instanceof Int_) {
            return [];
        }

        // 0 is the documented default/admin scope constant, not a "real" store.
        if ($value->value === 0) {
            return [];
        }

        return [
            $this->buildHardcodedStoreIdError($value->value, $methodName, $node->name->getStartLine()),
        ];
    }
}
