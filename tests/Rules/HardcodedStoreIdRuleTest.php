<?php

declare(strict_types=1);

namespace CoreCommerce\PHPStanOpenMage\Tests\Rules;

use CoreCommerce\PHPStanOpenMage\Rules\HardcodedStoreIdRule;
use PHPStan\Rules\Rule;
use PHPStan\Testing\RuleTestCase;

/**
 * @extends RuleTestCase<HardcodedStoreIdRule>
 */
final class HardcodedStoreIdRuleTest extends RuleTestCase
{
    protected function getRule(): Rule
    {
        return new HardcodedStoreIdRule();
    }

    public function testDetectsHardcodedStoreIdInGetStore(): void
    {
        $this->analyse([__DIR__ . '/../data/hardcoded-store-id-method-call.php'], [
            [
                'Hardcoded store ID 3 passed to getStore(). Resolve the store from context '
                    . '(current store, an injected store id, or the default scope constant) '
                    . 'instead of a literal value, since store IDs are not stable across environments.',
                7,
            ],
        ]);
    }
}
