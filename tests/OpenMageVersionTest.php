<?php

declare(strict_types=1);

namespace CoreCommerce\PHPStanOpenMage\Tests;

use CoreCommerce\PHPStanOpenMage\OpenMageVersion;
use PHPUnit\Framework\TestCase;

final class OpenMageVersionTest extends TestCase
{
    private const ROOTS = __DIR__ . '/data/mage-php';

    public function testDetectsTheVersionFromAppMagePhp(): void
    {
        // The 20.x file also carries 19.5.3; getOpenMageMajorVersion() decides.
        self::assertSame('20.16.0', OpenMageVersion::detect(self::ROOTS . '/openmage-20'));
        self::assertSame('19.4.0', OpenMageVersion::detect(self::ROOTS . '/openmage-19'));
        self::assertSame('1.9.4.5', OpenMageVersion::detect(self::ROOTS . '/magento-1'));
        self::assertNull(OpenMageVersion::detect(self::ROOTS . '/missing'));
    }

    public function testReadsTheReleaseANoteNames(): void
    {
        self::assertSame('20.17.0', OpenMageVersion::removedIn('Removed in 20.17.0.'));
        self::assertSame('20.0.0', OpenMageVersion::removedIn('Class "X" was removed from OpenMage core. Removed in 20.0.0, use Y.'));
        self::assertSame('20.17.0', OpenMageVersion::removedIn('has been ignored since OpenMage 20.17.0, core runs its own.'));
        self::assertNull(OpenMageVersion::removedIn('Removed between 19.4.0 and 20.19.4.'));
        self::assertNull(OpenMageVersion::removedIn('Own admin frontName.'));
    }

    public function testBreaksOnUpgradeOnlyForNewerReleases(): void
    {
        $note = 'Removed in 20.17.0.';
        self::assertSame('20.17.0', OpenMageVersion::breaksOnUpgradeTo($note, '20.16.0'));
        self::assertSame('20.17.0', OpenMageVersion::breaksOnUpgradeTo($note, '1.9.4.5'));
        self::assertNull(OpenMageVersion::breaksOnUpgradeTo($note, '20.17.0'));
        self::assertNull(OpenMageVersion::breaksOnUpgradeTo($note, '20.19.4'));
        self::assertNull(OpenMageVersion::breaksOnUpgradeTo($note, null));
        self::assertNull(OpenMageVersion::breaksOnUpgradeTo('No release named.', '20.16.0'));
    }
}
