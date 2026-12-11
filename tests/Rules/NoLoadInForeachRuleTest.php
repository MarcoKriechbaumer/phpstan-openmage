<?php

declare(strict_types=1);

namespace CoreCommerce\PHPStanOpenMage\Tests\Rules;

use CoreCommerce\PHPStanOpenMage\Rules\NoLoadInForeachRule;
use PHPStan\Rules\Rule;
use PHPStan\Testing\RuleTestCase;

/**
 * @extends RuleTestCase<NoLoadInForeachRule>
 */
final class NoLoadInForeachRuleTest extends RuleTestCase
{
    protected function getRule(): Rule
    {
        return new NoLoadInForeachRule();
    }

    public function testDetectsLoadInsideForeach(): void
    {
        $this->analyse([__DIR__ . '/../data/load-in-foreach.php'], [
            ['Avoid calling load() inside a loop. Use a collection / resource model instead.', 10],
            // Nested loops: reported once, by the inner foreach.
            ['Avoid calling load() inside a loop. Use a collection / resource model instead.', 21],
            // In a multi-line chain: the line of the method name.
            ['Avoid calling load() inside a loop. Use a collection / resource model instead.', 44],
        ]);
    }

    public function testDetectsLoadInsideForWhileAndDoLoops(): void
    {
        $message = 'Avoid calling load() inside a loop. Use a collection / resource model instead.';

        $this->analyse([__DIR__ . '/../data/load-in-other-loops.php'], [
            [$message, 8],
            // for: the init expression runs once and is not reported.
            [$message, 15],
            [$message, 22],
            // while: the condition runs on every pass.
            [$message, 28],
            // Nested loops: reported once, by the inner foreach.
            [$message, 37],
        ]);
    }

    public function testSkipsTheFallbackOfALookupMap(): void
    {
        $message = 'Avoid calling load() inside a loop. Use a collection / resource model instead.';

        $this->analyse([__DIR__ . '/../data/load-in-loop-fallback.php'], [
            [$message, 25],
            [$message, 28],
            [$message, 29],
            [$message, 30],
        ]);
    }
}
