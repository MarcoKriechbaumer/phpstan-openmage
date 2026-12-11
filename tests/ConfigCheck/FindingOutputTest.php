<?php

declare(strict_types=1);

namespace CoreCommerce\PHPStanOpenMage\Tests\ConfigCheck;

use CoreCommerce\PHPStanOpenMage\ConfigCheck\ConfigClassFinding;
use CoreCommerce\PHPStanOpenMage\ConfigCheck\FindingOutput;
use PHPUnit\Framework\TestCase;

final class FindingOutputTest extends TestCase
{
    /**
     * @return list<ConfigClassFinding>
     */
    private static function findings(): array
    {
        return [
            new ConfigClassFinding('a.xml', 3, 'Mage_Later_Class', 'class', 'Removed in 20.17.0.'),
            new ConfigClassFinding('a.xml', 5, 'Mage_Gone_Class', 'class', 'Removed in 20.0.1.'),
        ];
    }

    public function testListsFindingsThatOnlyBreakOnUpgradeLast(): void
    {
        self::assertSame(
            "a.xml:5: removed class \"Mage_Gone_Class\" - Removed in 20.0.1.\n\n"
            . "1 of them only break on upgrade, the installed OpenMage 20.16.0 is older than the release named:\n"
            . "a.xml:3: removed class \"Mage_Later_Class\" - Removed in 20.17.0.\n",
            FindingOutput::text(self::findings(), '20.16.0'),
        );
    }

    public function testWithoutAKnownVersionEverythingCountsAsBrokenNow(): void
    {
        self::assertSame(
            "a.xml:3: removed class \"Mage_Later_Class\" - Removed in 20.17.0.\n"
            . "a.xml:5: removed class \"Mage_Gone_Class\" - Removed in 20.0.1.\n",
            FindingOutput::text(self::findings(), null),
        );
    }

    public function testJsonNamesTheUpgradeRelease(): void
    {
        $decoded = json_decode(FindingOutput::json(self::findings(), '20.16.0'), true);
        self::assertIsArray($decoded);
        self::assertSame(['20.17.0', null], array_column($decoded, 'upgrade'));
    }

    public function testInstalledVersionComesFromTheOptionOrAppMagePhp(): void
    {
        self::assertSame('20.10.0', FindingOutput::installedVersion('20.10.0', '/nowhere')[0]);
        self::assertSame('20.16.0', FindingOutput::installedVersion(null, __DIR__ . '/../data/mage-php/openmage-20')[0]);
        self::assertNull(FindingOutput::installedVersion(null, '/nowhere')[0]);
    }
}
