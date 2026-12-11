<?php

declare(strict_types=1);

namespace CoreCommerce\PHPStanOpenMage\Tests\ConfigCheck;

use CoreCommerce\PHPStanOpenMage\ConfigCheck\SystemXmlChecker;
use PHPUnit\Framework\TestCase;

final class SystemXmlCheckerTest extends TestCase
{
    private const FIXTURE = __DIR__ . '/../data/config-xml/system-with-removed-models.xml';
    private const ROOT = __DIR__ . '/../data/rewrite-root';

    public function testReadsCorePrefixesOfModelsAndBlocks(): void
    {
        self::assertSame(
            [
                'model' => ['samplegroup' => 'Mage_SampleGroup_Model'],
                'block' => ['samplegroup' => 'Mage_SampleGroup_Block'],
            ],
            SystemXmlChecker::corePrefixes(self::ROOT)
        );
    }

    public function testFindsRemovedModelsAndBlocksOnSectionsGroupsAndFields(): void
    {
        $checker = new SystemXmlChecker(
            [
                'Mage_SampleGroup_Block_Gone_Section_Block' => 'Removed in 20.x.',
                'Mage_SampleGroup_Block_Gone_Group_Block' => 'Removed too.',
                'Mage_SampleGroup_Model_Gone_Source' => 'Gone as well.',
                'Mage_Other_Group_Model_Gone_Backend' => 'No prefix configured.',
                'mage_samplegroup_block_literal_gone' => 'Class names are case-insensitive.',
                'Mage_SampleGroup_Model_Literal_Gone' => 'Literal class name.',
                'Mage_SampleGroup_Block_Gone_Block' => 'A block, but the node asks for a model.',
            ],
            [],
            SystemXmlChecker::corePrefixes(self::ROOT),
        );

        $findings = $checker->checkFile(self::FIXTURE);

        self::assertSame(
            [
                ['systemXmlClass', 'samplegroup/gone_section_block', 5],
                ['systemXmlClass', 'samplegroup/gone_group_block', 8],
                // The "::method" suffix is kept in the value, but not resolved.
                ['systemXmlClass', 'samplegroup/gone_source::toOptionArray', 12],
                ['systemXmlClass', 'other_group/gone_backend', 22],
                ['systemXmlClass', 'Mage_SampleGroup_Block_Literal_Gone', 23],
                ['systemXmlClass', 'mage_samplegroup_model_literal_gone', 26],
                ['systemXmlClass', 'samplegroup/gone_source', 34],
            ],
            array_map(static fn ($finding) => [$finding->kind, $finding->value, $finding->line], $findings)
        );

        self::assertSame(
            'frontend_model of foo_bar is Mage_SampleGroup_Block_Gone_Section_Block, which no longer exists. Removed in 20.x.',
            $findings[0]->note
        );
        self::assertSame(
            'frontend_model of foo_bar/general is Mage_SampleGroup_Block_Gone_Group_Block, which no longer exists. Removed too.',
            $findings[1]->note
        );
        self::assertSame(
            'source_model of foo_bar/general/mode is Mage_SampleGroup_Model_Gone_Source, which no longer exists. Gone as well.',
            $findings[2]->note
        );
        self::assertSame(
            'backend_model of foo_bar/general/secret is Mage_Other_Group_Model_Gone_Backend, which no longer exists. No prefix configured.',
            $findings[3]->note
        );
        self::assertStringContainsString('source_model of foo_bar/general/nested/inner is', $findings[6]->note);
    }

    public function testFindsRemovedAliases(): void
    {
        $checker = new SystemXmlChecker([], ['SampleGroup/Gone_Source' => 'Alias removed.'], SystemXmlChecker::corePrefixes(self::ROOT));

        $findings = $checker->checkFile(self::FIXTURE);

        self::assertSame(
            [
                ['samplegroup/gone_source::toOptionArray', 12],
                ['samplegroup/gone_source', 34],
            ],
            array_map(static fn ($finding) => [$finding->value, $finding->line], $findings)
        );
        self::assertStringEndsWith('which no longer exists. Alias removed.', $findings[0]->note);
    }

    public function testOutputFormat(): void
    {
        $findings = (new SystemXmlChecker(['Mage_Other_Group_Model_Gone_Backend' => 'Removed in 20.x.'], []))->checkFile(self::FIXTURE);

        self::assertSame(
            self::FIXTURE . ':22: system.xml model "other_group/gone_backend" - backend_model of foo_bar/general/secret is Mage_Other_Group_Model_Gone_Backend, which no longer exists. Removed in 20.x.',
            (string) $findings[0]
        );
    }

    public function testEmptyRegistryProducesNoFindings(): void
    {
        self::assertSame([], (new SystemXmlChecker([], []))->checkFile(self::FIXTURE));
    }

    public function testFileWithoutSectionsProducesNoFindings(): void
    {
        $checker = new SystemXmlChecker(['Mage_SampleGroup_Model_Gone_Source' => 'x'], []);

        self::assertSame([], $checker->checkFile(__DIR__ . '/../data/config-xml/clean.xml'));
    }

    public function testUnreadableFileProducesNoFindingsInsteadOfThrowing(): void
    {
        self::assertSame([], (new SystemXmlChecker(['a' => 'b'], []))->checkFile(__DIR__ . '/../data/config-xml/does-not-exist.xml'));
    }
}
