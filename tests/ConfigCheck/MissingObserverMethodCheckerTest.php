<?php

declare(strict_types=1);

namespace CoreCommerce\PHPStanOpenMage\Tests\ConfigCheck;

use CoreCommerce\PHPStanOpenMage\ConfigCheck\InstallationClassMap;
use CoreCommerce\PHPStanOpenMage\ConfigCheck\MissingObserverMethodChecker;
use PHPUnit\Framework\TestCase;

final class MissingObserverMethodCheckerTest extends TestCase
{
    private const ROOT = __DIR__ . '/../data/observer-method-root';
    private const LOCAL = self::ROOT . '/app/code/local/Foo/Bar/etc/config.xml';
    private const COMMUNITY = self::ROOT . '/app/code/community/Foo/Ext/etc/config.xml';

    private function _checker(): MissingObserverMethodChecker
    {
        return new MissingObserverMethodChecker(
            self::ROOT,
            InstallationClassMap::build(self::ROOT, [self::LOCAL, self::COMMUNITY]),
        );
    }

    public function testFindsObserversWhoseMethodDoesNotExist(): void
    {
        $findings = $this->_checker()->checkFile(self::LOCAL);

        // Not reported: method present, inherited from a local and from a core
        // parent, matched case-insensitively, an unknown
        // parent, a disabled observer, core classes, a class without a file
        // and an observer without method.
        self::assertSame(
            [
                ['missingObserverMethod', 'Foo_Bar_Model_Observer::missingMethod', 14],
                // Declarations in comments do not count.
                ['missingObserverMethod', 'Foo_Bar_Model_Observer::commentedOut', 34],
                // __call() does not count, core uses method_exists().
                ['missingObserverMethod', 'Foo_Bar_Model_Magic::anything', 38],
                // Alias of an extension group declared in another module.
                ['missingObserverMethod', 'Foo_Ext_Model_Observer::missingMethod', 51],
                // The rewrite replaces Foo_Ext_Model_Rewritable.
                ['missingObserverMethod', 'Foo_Bar_Model_RewrittenObserver::originalOnly', 60],
            ],
            array_map(static fn ($finding) => [$finding->kind, $finding->value, $finding->line], $findings)
        );

        self::assertSame(
            'observer "missing" never runs: missingMethod() does not exist on Foo_Bar_Model_Observer or its parents. Core skips it silently outside developer mode and throws in developer mode.',
            $findings[0]->note
        );
    }

    public function testChecksCommunityModules(): void
    {
        $findings = $this->_checker()->checkFile(self::COMMUNITY);

        self::assertSame(
            [['missingObserverMethod', 'Foo_Ext_Model_Observer::extMetod', 12]],
            array_map(static fn ($finding) => [$finding->kind, $finding->value, $finding->line], $findings)
        );
    }

    public function testOutputFormat(): void
    {
        $findings = $this->_checker()->checkFile(self::COMMUNITY);

        self::assertSame(
            self::COMMUNITY . ':12: missing observer method Foo_Ext_Model_Observer::extMetod() - observer "ext_missing" never runs: extMetod() does not exist on Foo_Ext_Model_Observer or its parents. Core skips it silently outside developer mode and throws in developer mode.',
            (string) $findings[0]
        );
    }

    public function testCleanFileProducesNoFindings(): void
    {
        self::assertSame([], $this->_checker()->checkFile(__DIR__ . '/../data/config-xml/clean.xml'));
    }

    public function testUnreadableFileProducesNoFindingsInsteadOfThrowing(): void
    {
        self::assertSame([], $this->_checker()->checkFile(__DIR__ . '/../data/config-xml/does-not-exist.xml'));
    }
}
