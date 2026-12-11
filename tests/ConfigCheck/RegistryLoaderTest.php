<?php

declare(strict_types=1);

namespace CoreCommerce\PHPStanOpenMage\Tests\ConfigCheck;

use CoreCommerce\PHPStanOpenMage\ConfigCheck\RegistryLoader;
use PHPUnit\Framework\TestCase;

/**
 * Loads this package's actual shipped config/*.neon files - the same files
 * extension.neon wires into the PHPStan rules. Nothing here was verifiable
 * by PHPStan's RuleTestCase (those tests construct rules with hand-written
 * arrays), so this is the only automated check that the real, generated
 * removed-classes.neon is syntactically valid and structurally what
 * RegistryLoader/ConfigClassChecker/the PHPStan rules all expect.
 */
final class RegistryLoaderTest extends TestCase
{
    private const PACKAGE_ROOT = __DIR__ . '/../..';

    public function testLoadsRealRemovedClassesRegistry(): void
    {
        $registry = RegistryLoader::load(self::PACKAGE_ROOT);

        self::assertGreaterThanOrEqual(50, count($registry['removedClasses']));

        foreach ($registry['removedClasses'] as $className => $note) {
            self::assertMatchesRegularExpression('/^[A-Za-z][A-Za-z0-9_]*$/', $className);
            self::assertNotSame('', trim($note));
        }
    }

    public function testLoadsRealRemovedEventsRegistry(): void
    {
        $registry = RegistryLoader::load(self::PACKAGE_ROOT);

        self::assertArrayHasKey('sendfriend_product', $registry['removedEvents']);

        foreach ($registry['removedEvents'] as $event => $note) {
            self::assertMatchesRegularExpression('/^[a-z][a-z0-9_]*$/', $event);
            self::assertNotSame('', trim($note));
        }
    }

    public function testRemovedAliasesRegistryLoadsAsEmptyArray(): void
    {
        // Documents current state (see README "Registry-Status im Detail"):
        // factory aliases need a config.xml-based diff this project doesn't
        // yet do, so this stays empty until that's built. If this test ever
        // fails because someone seeded real entries, that's a good failure -
        // update the assertion, not the registry.
        $registry = RegistryLoader::load(self::PACKAGE_ROOT);

        self::assertSame([], $registry['removedAliases']);
    }

    public function testReturnsEmptyArraysForNonExistentPackageRoot(): void
    {
        $registry = RegistryLoader::load('/nonexistent/path');

        self::assertSame([], $registry['removedClasses']);
        self::assertSame([], $registry['removedAliases']);
        self::assertSame([], $registry['removedMethods']);
        self::assertSame([], $registry['removedEvents']);
        self::assertSame([], $registry['deprecatedNodes']);
    }
}
