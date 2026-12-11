<?php

declare(strict_types=1);

namespace CoreCommerce\PHPStanOpenMage\Tests\Rules;

use CoreCommerce\PHPStanOpenMage\Rules\InterpolatedSqlRule;
use PHPStan\Rules\Rule;
use PHPStan\Testing\RuleTestCase;

/**
 * @extends RuleTestCase<InterpolatedSqlRule>
 */
final class InterpolatedSqlRuleTest extends RuleTestCase
{
    protected function getRule(): Rule
    {
        return new InterpolatedSqlRule($this->createReflectionProvider());
    }

    public static function getAdditionalConfigFiles(): array
    {
        return [__DIR__ . '/visitor.neon'];
    }

    public function testReportsSqlBuiltFromNonConstantValues(): void
    {
        $message = static fn (string $method, string $part): string => sprintf(
            'SQL passed to %s() is built from %s, which is not a constant, a number or a quoted value. '
                . 'Bind it with a ? placeholder instead of interpolating or concatenating it.',
            $method,
            $part
        );

        $this->analyse([__DIR__ . '/../data/interpolated-sql.php'], [
            [$message('fetchAll', '$productId'), 7],
            [$message('query', '$sku'), 8],
            [$message('fetchOne', '$sku'), 9],
            [$message('query', '\\implode(\' AND \', $conditions)'), 16],
            [$message('prepare', '$limit'), 19],
            [$message('joinLeft', '$storeId'), 24],
            [$message('where', '$storeId'), 25],
            [$message('update', '$id'), 30],
            [$message('delete', '$id'), 31],
            // In a multi-line chain: the line of the method name.
            [$message('joinLeft', '$storeId'), 64],
            [$message('where', '$storeId'), 65],
        ]);
    }
}
