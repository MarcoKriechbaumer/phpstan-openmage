<?php

declare(strict_types=1);

namespace CoreCommerce\PHPStanOpenMage\Tests\ConfigCheck;

use CoreCommerce\PHPStanOpenMage\ConfigCheck\AreaEventChecker;
use PHPUnit\Framework\TestCase;

final class AreaEventCheckerTest extends TestCase
{
    public function testFindsEarlyEventObserversDeclaredInAreaScope(): void
    {
        $findings = (new AreaEventChecker())->checkFile(__DIR__ . '/../data/config-xml/module-with-area-scoped-router.xml');

        self::assertCount(2, $findings);

        self::assertSame('controller_front_init_routers', $findings[0]->value);
        self::assertSame('areaEvent', $findings[0]->kind);
        self::assertSame(19, $findings[0]->line);
        self::assertStringContainsString('"foo_bar_router" is declared under <frontend>', $findings[0]->note);

        self::assertSame('controller_front_init_before', $findings[1]->value);
        self::assertSame(39, $findings[1]->line);
        self::assertStringContainsString('<adminhtml>', $findings[1]->note);
    }

    public function testCleanFileProducesNoFindings(): void
    {
        self::assertSame([], (new AreaEventChecker())->checkFile(__DIR__ . '/../data/config-xml/clean.xml'));
    }

    public function testUnreadableFileProducesNoFindingsInsteadOfThrowing(): void
    {
        self::assertSame([], (new AreaEventChecker())->checkFile(__DIR__ . '/../data/config-xml/does-not-exist.xml'));
    }
}
