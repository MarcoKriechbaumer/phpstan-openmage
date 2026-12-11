<?php

declare(strict_types=1);

namespace CoreCommerce\PHPStanOpenMage\Rules;

use CoreCommerce\PHPStanOpenMage\Rules\Concerns\BuildsHardcodedStoreIdError;
use PhpParser\Node;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PhpParser\Node\Scalar\Int_;
use PHPStan\Analyser\Scope;
use PHPStan\Rules\Rule;

/**
 * Static-call counterpart to HardcodedStoreIdRule. Mage::getStoreConfig() and
 * Mage::getStoreConfigFlag() are static shortcuts onto Mage::app()->getStore()
 * under the hood, not instance methods, so they need their own node type.
 *
 * @implements Rule<StaticCall>
 */
final class HardcodedStoreIdStaticCallRule implements Rule
{
    use BuildsHardcodedStoreIdError;

    /**
     * Method name => zero-based argument position of the store-scope argument.
     *
     * @var array<string, int>
     */
    private const STORE_SCOPE_METHODS = [
        'getStoreConfig' => 1,
        'getStoreConfigFlag' => 1,
    ];

    public function getNodeType(): string
    {
        return StaticCall::class;
    }

    public function processNode(Node $node, Scope $scope): array
    {
        if (!$node instanceof StaticCall) {
            return [];
        }

        if (!$node->class instanceof Name || $node->class->toString() !== 'Mage') {
            return [];
        }

        if (!$node->name instanceof Identifier) {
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

        if ($value->value === 0) {
            return [];
        }

        return [
            $this->buildHardcodedStoreIdError($value->value, 'Mage::' . $methodName, $node->getStartLine()),
        ];
    }
}
