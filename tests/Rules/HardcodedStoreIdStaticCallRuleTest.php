<?php

declare(strict_types=1);

namespace CoreCommerce\PHPStanOpenMage\Tests\Rules;

use CoreCommerce\PHPStanOpenMage\Rules\HardcodedStoreIdStaticCallRule;
use PHPStan\Rules\Rule;
use PHPStan\Testing\RuleTestCase;

/**
 * @extends RuleTestCase<HardcodedStoreIdStaticCallRule>
 */
final class HardcodedStoreIdStaticCallRuleTest extends RuleTestCase
{
    protected function getRule(): Rule
    {
        return new HardcodedStoreIdStaticCallRule();
    }

    public function testDetectsHardcodedStoreIdInGetStoreConfig(): void
    {
        $this->analyse([__DIR__ . '/../data/hardcoded-store-id-static-call.php'], [
            [
                'Hardcoded store ID 3 passed to Mage::getStoreConfig(). Resolve the store from context '
                    . '(current store, an injected store id, or the default scope constant) '
                    . 'instead of a literal value, since store IDs are not stable across environments.',
                7,
            ],
        ]);
    }
}
