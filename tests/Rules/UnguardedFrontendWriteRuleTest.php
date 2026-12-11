<?php

declare(strict_types=1);

namespace CoreCommerce\PHPStanOpenMage\Tests\Rules;

use CoreCommerce\PHPStanOpenMage\Collectors\FrontendActionCollector;
use CoreCommerce\PHPStanOpenMage\Rules\UnguardedFrontendWriteRule;
use PHPStan\Rules\Rule;
use PHPStan\Testing\RuleTestCase;

/**
 * @extends RuleTestCase<UnguardedFrontendWriteRule>
 */
final class UnguardedFrontendWriteRuleTest extends RuleTestCase
{
    protected function getRule(): Rule
    {
        require_once __DIR__ . '/../data/frontend-controller-stubs.php';

        return new UnguardedFrontendWriteRule();
    }

    protected function getCollectors(): array
    {
        return [new FrontendActionCollector($this->createReflectionProvider())];
    }

    public static function getAdditionalConfigFiles(): array
    {
        return [__DIR__ . '/visitor.neon'];
    }

    public function testReportsUnguardedWritesInFrontendActions(): void
    {
        $message = static fn (string $action, string $write): string => sprintf(
            'Frontend action %s() writes to the database (%s) without a form key check (_validateFormKey()), '
                . 'a customer login check or a preDispatch() guard. Every frontend route is public.',
            $action,
            $write
        );

        $this->analyse([__DIR__ . '/../data/unguarded-frontend-write.php'], [
            [$message('Foo_Bar_IndexController::indexAction', 'query() with write SQL'), 12],
            [$message('Foo_Bar_IndexController::saveAction', 'save()'), 19],
            [$message('Foo_Bar_IndexController::adapterAction', 'adapter insert()'), 25],
        ]);
    }
}
