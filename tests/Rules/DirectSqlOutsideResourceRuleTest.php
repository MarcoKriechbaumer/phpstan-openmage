<?php

declare(strict_types=1);

namespace CoreCommerce\PHPStanOpenMage\Tests\Rules;

use CoreCommerce\PHPStanOpenMage\Rules\DirectSqlOutsideResourceRule;
use PHPStan\Rules\Rule;
use PHPStan\Testing\RuleTestCase;

/**
 * @extends RuleTestCase<DirectSqlOutsideResourceRule>
 */
final class DirectSqlOutsideResourceRuleTest extends RuleTestCase
{
    protected function getRule(): Rule
    {
        return new DirectSqlOutsideResourceRule($this->createReflectionProvider());
    }

    public function testFlagsRawFetchAllOutsideResourceClass(): void
    {
        $this->analyse([__DIR__ . '/../data/direct-sql-outside-resource.php'], [
            [
                'Direct adapter call fetchAll() outside a resource model / resource collection class. '
                    . 'Use a collection or resource model instead of querying the adapter directly.',
                11,
            ],
            [
                'Direct adapter call fetchAll() outside a resource model / resource collection class. '
                    . 'Use a collection or resource model instead of querying the adapter directly.',
                16,
            ],
            [
                // In a multi-line chain: the line of the method name.
                'Direct adapter call fetchAll() outside a resource model / resource collection class. '
                    . 'Use a collection or resource model instead of querying the adapter directly.',
                27,
            ],
        ]);
    }

    public function testReportsQueryOnceAndNotTheStatementFetch(): void
    {
        $message = static fn (string $method): string => sprintf(
            'Direct adapter call %s() outside a resource model / resource collection class. '
                . 'Use a collection or resource model instead of querying the adapter directly.',
            $method
        );

        $this->analyse([__DIR__ . '/../data/direct-sql-statements.php'], [
            [$message('query'), 9],
            [$message('query'), 14],
            [$message('query'), 29],
        ]);
    }

    public function testReportsWritesAndPreparedStatementsOnKnownAdapters(): void
    {
        $message = static fn (string $method): string => sprintf(
            'Direct adapter call %s() outside a resource model / resource collection class. '
                . 'Use a collection or resource model instead of querying the adapter directly.',
            $method
        );

        $this->analyse([__DIR__ . '/../data/direct-sql-write-methods.php'], [
            [$message('insert'), 9],
            [$message('insertOnDuplicate'), 10],
            [$message('update'), 11],
            [$message('delete'), 12],
            [$message('prepare'), 13],
            [$message('prepare'), 18],
            [$message('exec'), 21],
            [$message('update'), 29],
            [$message('exec'), 30],
        ]);
    }

    public function testAllowsRawFetchAllInsideResourceModelClass(): void
    {
        $this->analyse([__DIR__ . '/../data/direct-sql-in-resource-model.php'], []);
    }
}
