<?php

declare(strict_types=1);

namespace CoreCommerce\PHPStanOpenMage\Tests\Type;

use CoreCommerce\PHPStanOpenMage\Rules\DirectSqlOutsideResourceRule;
use PHPStan\Rules\Rule;
use PHPStan\Testing\RuleTestCase;

/**
 * The connection from Mage::getSingleton('core/resource') is recognised as
 * an adapter, so writes on it are reported.
 *
 * @extends RuleTestCase<DirectSqlOutsideResourceRule>
 */
final class CoreResourceFactoryReturnTypeExtensionTest extends RuleTestCase
{
    protected function getRule(): Rule
    {
        require_once __DIR__ . '/../data/core-resource-stubs.php';

        return new DirectSqlOutsideResourceRule($this->createReflectionProvider());
    }

    public static function getAdditionalConfigFiles(): array
    {
        return [__DIR__ . '/core-resource.neon'];
    }

    public function testResolvesTheCoreResourceAlias(): void
    {
        $message = static fn (string $method): string => sprintf(
            'Direct adapter call %s() outside a resource model / resource collection class. '
                . 'Use a collection or resource model instead of querying the adapter directly.',
            $method
        );

        $this->analyse([__DIR__ . '/../data/core-resource-connection.php'], [
            [$message('update'), 11],
            [$message('delete'), 13],
        ]);
    }
}
