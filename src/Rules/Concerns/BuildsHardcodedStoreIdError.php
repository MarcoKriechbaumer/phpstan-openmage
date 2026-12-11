<?php

declare(strict_types=1);

namespace CoreCommerce\PHPStanOpenMage\Rules\Concerns;

use PHPStan\Rules\IdentifierRuleError;
use PHPStan\Rules\RuleErrorBuilder;

/**
 * Shared between HardcodedStoreIdRule (instance method calls, e.g.
 * Mage::app()->getStore(3)) and HardcodedStoreIdStaticCallRule (static
 * shortcut calls, e.g. Mage::getStoreConfig('path', 3)). Both emit the same
 * `openmage.hardcodedStoreId` identifier and message shape; only the AST node
 * type they match on differs, which PHPStan requires to be split across two
 * Rule classes.
 */
trait BuildsHardcodedStoreIdError
{
    private function buildHardcodedStoreIdError(int $storeId, string $methodName, int $line): IdentifierRuleError
    {
        return RuleErrorBuilder::message(sprintf(
            'Hardcoded store ID %d passed to %s(). Resolve the store from context '
            . '(current store, an injected store id, or the default scope constant) '
            . 'instead of a literal value, since store IDs are not stable across environments.',
            $storeId,
            $methodName
        ))
            ->identifier('openmage.hardcodedStoreId')
            ->line($line)
            ->build();
    }
}
