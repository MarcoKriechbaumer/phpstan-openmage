<?php

declare(strict_types=1);

namespace CoreCommerce\PHPStanOpenMage\Rules;

use PhpParser\Node;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PhpParser\Node\Scalar\String_;
use PHPStan\Analyser\Scope;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;

/**
 * Flags Mage factory calls that reference an alias removed from OpenMage core,
 * e.g. Mage::getModel('some/removed_model'). The alias map is supplied via the
 * openmage.removedAliases parameter (config/deprecations.neon).
 *
 * Stays inert while the registry is empty.
 *
 * @implements Rule<StaticCall>
 */
final class RemovedFactoryAliasRule implements Rule
{
    private const FACTORY_METHODS = [
        'getModel',
        'getSingleton',
        'getResourceModel',
        'getResourceSingleton',
        'getBlockSingleton',
        'helper',
    ];

    /**
     * @param array<string, string> $removedAliases alias => replacement note
     */
    public function __construct(private array $removedAliases)
    {
    }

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

        if (!$node->name instanceof Identifier
            || !in_array($node->name->toString(), self::FACTORY_METHODS, true)
        ) {
            return [];
        }

        $args = $node->getArgs();
        if (!isset($args[0]) || !$args[0]->value instanceof String_) {
            return [];
        }

        $alias = $args[0]->value->value;
        if (!isset($this->removedAliases[$alias])) {
            return [];
        }

        return [
            RuleErrorBuilder::message(sprintf(
                'Factory alias "%s" was removed from OpenMage core. %s',
                $alias,
                $this->removedAliases[$alias]
            ))
                ->identifier('openmage.removedAlias')
                ->line($node->getStartLine())
                ->build(),
        ];
    }
}
