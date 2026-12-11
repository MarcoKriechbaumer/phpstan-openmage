<?php

declare(strict_types=1);

namespace CoreCommerce\PHPStanOpenMage\Tests\ConfigCheck;

use CoreCommerce\PHPStanOpenMage\ConfigCheck\ConfigClassChecker;
use PHPUnit\Framework\TestCase;

final class ConfigClassCheckerTest extends TestCase
{
    private ConfigClassChecker $checker;

    protected function setUp(): void
    {
        $this->checker = new ConfigClassChecker(
            removedClasses: [
                'Mage_Admin_Model_Mysql4' => 'Removed in 20.16.0. Use Mage_Admin_Model_Resource_Acl directly.',
                'Mage_Removed_Direct_Observer' => 'Removed in 20.5.0. Use Foo_Bar_Model_Observer instead.',
            ],
            removedAliases: [
                'foo_bar/removed_alias_observer' => 'Removed in 20.5.0. Use foo_bar/observer instead.',
            ],
        );
    }

    public function testDoesNotReportGroupClassPrefix(): void
    {
        // <models><foo_bar><class> holds a class prefix, never a full class
        // name, so it is not checked even when it equals a registry key.
        $findings = $this->checker->checkFile(__DIR__ . '/../data/config-xml/module-with-removed-references.xml');

        self::assertNull($this->_findByValue($findings, 'Mage_Admin_Model_Mysql4'));
    }

    public function testFindsAliasStyleObserverReferencingRemovedAlias(): void
    {
        $findings = $this->checker->checkFile(__DIR__ . '/../data/config-xml/module-with-removed-references.xml');

        $aliasFinding = $this->_findByValue($findings, 'foo_bar/removed_alias_observer');
        self::assertNotNull($aliasFinding);
        self::assertSame('alias', $aliasFinding->kind);
        self::assertSame(13, $aliasFinding->line);
    }

    public function testFindsDirectStyleObserverReferencingRemovedClass(): void
    {
        $findings = $this->checker->checkFile(__DIR__ . '/../data/config-xml/module-with-removed-references.xml');

        $directFinding = $this->_findByValue($findings, 'Mage_Removed_Direct_Observer');
        self::assertNotNull($directFinding);
        self::assertSame('class', $directFinding->kind);
        self::assertSame(17, $directFinding->line);
    }

    public function testDoesNotFlagCleanObserverReference(): void
    {
        $findings = $this->checker->checkFile(__DIR__ . '/../data/config-xml/module-with-removed-references.xml');

        self::assertNull($this->_findByValue($findings, 'foo_bar/observer'));
    }

    public function testReturnsExactlyTwoFindingsForTheFixture(): void
    {
        $findings = $this->checker->checkFile(__DIR__ . '/../data/config-xml/module-with-removed-references.xml');

        self::assertCount(2, $findings);
    }

    public function testCleanFileProducesNoFindings(): void
    {
        $findings = $this->checker->checkFile(__DIR__ . '/../data/config-xml/clean.xml');

        self::assertSame([], $findings);
    }

    public function testUnreadableFileProducesNoFindingsInsteadOfThrowing(): void
    {
        $findings = $this->checker->checkFile(__DIR__ . '/../data/config-xml/does-not-exist.xml');

        self::assertSame([], $findings);
    }

    /**
     * @param \CoreCommerce\PHPStanOpenMage\ConfigCheck\ConfigClassFinding[] $findings
     */
    private function _findByValue(array $findings, string $value): ?\CoreCommerce\PHPStanOpenMage\ConfigCheck\ConfigClassFinding
    {
        foreach ($findings as $finding) {
            if ($finding->value === $value) {
                return $finding;
            }
        }

        return null;
    }
}
