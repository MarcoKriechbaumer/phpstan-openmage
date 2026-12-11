<?php

declare(strict_types=1);

namespace CoreCommerce\PHPStanOpenMage\Tests\Rules;

use CoreCommerce\PHPStanOpenMage\Rules\RemovedFactoryAliasRule;
use PHPStan\Rules\Rule;
use PHPStan\Testing\RuleTestCase;

/**
 * @extends RuleTestCase<RemovedFactoryAliasRule>
 */
final class RemovedFactoryAliasRuleTest extends RuleTestCase
{
    protected function getRule(): Rule
    {
        return new RemovedFactoryAliasRule([
            'some/removed_alias' => 'Removed in 20.x. Use some/replacement instead.',
        ]);
    }

    public function testDetectsRemovedFactoryAlias(): void
    {
        $this->analyse([__DIR__ . '/../data/removed-factory-alias.php'], [
            [
                'Factory alias "some/removed_alias" was removed from OpenMage core. '
                    . 'Removed in 20.x. Use some/replacement instead.',
                7,
            ],
        ]);
    }
}
