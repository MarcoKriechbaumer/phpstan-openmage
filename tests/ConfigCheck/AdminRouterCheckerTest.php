<?php

declare(strict_types=1);

namespace CoreCommerce\PHPStanOpenMage\Tests\ConfigCheck;

use CoreCommerce\PHPStanOpenMage\ConfigCheck\AdminRouterChecker;
use PHPUnit\Framework\TestCase;

final class AdminRouterCheckerTest extends TestCase
{
    public function testFindsOwnAdminFrontNameButNotAdminhtmlModules(): void
    {
        $findings = (new AdminRouterChecker())->checkFile(__DIR__ . '/../data/config-xml/module-with-admin-router.xml');

        self::assertCount(1, $findings);
        self::assertSame('foo_bar', $findings[0]->value);
        self::assertSame('adminRouter', $findings[0]->kind);
        self::assertSame(5, $findings[0]->line);
        self::assertStringContainsString('own admin frontName "foo_bar"', $findings[0]->note);
        self::assertStringContainsString('<Foo_Bar before="Mage_Adminhtml">Foo_Bar_Adminhtml</Foo_Bar>', $findings[0]->note);
    }

    public function testCleanFileProducesNoFindings(): void
    {
        self::assertSame([], (new AdminRouterChecker())->checkFile(__DIR__ . '/../data/config-xml/clean.xml'));
    }

    public function testUnreadableFileProducesNoFindingsInsteadOfThrowing(): void
    {
        self::assertSame([], (new AdminRouterChecker())->checkFile(__DIR__ . '/../data/config-xml/does-not-exist.xml'));
    }
}
