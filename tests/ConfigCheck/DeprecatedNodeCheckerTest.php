<?php

declare(strict_types=1);

namespace CoreCommerce\PHPStanOpenMage\Tests\ConfigCheck;

use CoreCommerce\PHPStanOpenMage\ConfigCheck\DeprecatedNodeChecker;
use CoreCommerce\PHPStanOpenMage\ConfigCheck\RegistryLoader;
use PHPUnit\Framework\TestCase;

final class DeprecatedNodeCheckerTest extends TestCase
{
    private const REGISTRY = ['salesrule_mysql4' => 'salesrule_resource'];

    public function testFindsRewritesAndEntitiesUnderTheOldNodeOnly(): void
    {
        $findings = (new DeprecatedNodeChecker(self::REGISTRY))
            ->checkFile(__DIR__ . '/../data/config-xml/module-with-deprecated-nodes.xml');

        // rule_collection is declared under <salesrule_resource> as well.
        self::assertSame(
            ['salesrule_mysql4/rule', 'salesrule_mysql4/rule_extra'],
            array_map(static fn ($finding) => $finding->value, $findings)
        );
        self::assertSame([9, 12], array_map(static fn ($finding) => $finding->line, $findings));
        self::assertSame('deprecatedNode', $findings[0]->kind);
        self::assertStringContainsString('rewrite', $findings[0]->note);
        self::assertStringContainsString('ignored since OpenMage 20.17.0', $findings[0]->note);
        self::assertStringContainsString('Move it to <salesrule_resource>', $findings[0]->note);
        self::assertStringContainsString('entity (table) definition', $findings[1]->note);
    }

    public function testEntryDeclaredUnderTheCurrentNameInAnotherModuleIsNotReported(): void
    {
        $fix = __DIR__ . '/../data/config-xml/module-moving-deprecated-nodes.xml';
        $findings = (new DeprecatedNodeChecker(self::REGISTRY, DeprecatedNodeChecker::declared([$fix])))
            ->checkFile(__DIR__ . '/../data/config-xml/module-with-deprecated-nodes.xml');

        self::assertSame(['salesrule_mysql4/rule'], array_map(static fn ($finding) => $finding->value, $findings));
    }

    public function testNodeNotInTheRegistryIsIgnored(): void
    {
        self::assertSame([], (new DeprecatedNodeChecker([]))
            ->checkFile(__DIR__ . '/../data/config-xml/module-with-deprecated-nodes.xml'));
    }

    public function testRealRegistryKnowsTheFortyTwoCoreGroups(): void
    {
        $registry = RegistryLoader::load(__DIR__ . '/../..');

        self::assertCount(42, $registry['deprecatedNodes']);
        self::assertSame('salesrule_resource', $registry['deprecatedNodes']['salesrule_mysql4']);
        self::assertSame('catalog_resource', $registry['deprecatedNodes']['catalog_resource_eav_mysql4']);
    }

    public function testCleanFileProducesNoFindings(): void
    {
        self::assertSame([], (new DeprecatedNodeChecker(self::REGISTRY))
            ->checkFile(__DIR__ . '/../data/config-xml/clean.xml'));
    }

    public function testUnreadableFileProducesNoFindingsInsteadOfThrowing(): void
    {
        self::assertSame([], (new DeprecatedNodeChecker(self::REGISTRY))
            ->checkFile(__DIR__ . '/../data/config-xml/does-not-exist.xml'));
    }
}
