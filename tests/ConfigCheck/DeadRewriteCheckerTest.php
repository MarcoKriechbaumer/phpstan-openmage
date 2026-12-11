<?php

declare(strict_types=1);

namespace CoreCommerce\PHPStanOpenMage\Tests\ConfigCheck;

use CoreCommerce\PHPStanOpenMage\ConfigCheck\DeadRewriteChecker;
use PHPUnit\Framework\TestCase;

final class DeadRewriteCheckerTest extends TestCase
{
    private const FIXTURE = __DIR__ . '/../data/config-xml/module-with-dead-rewrites.xml';
    private const ROOT = __DIR__ . '/../data/rewrite-root';

    public function testReadsCorePrefixesOfAllThreeTypes(): void
    {
        self::assertSame(
            [
                'model' => ['samplegroup' => 'Mage_SampleGroup_Model'],
                'block' => ['samplegroup' => 'Mage_SampleGroup_Block'],
                'helper' => ['samplegroup' => 'Mage_SampleGroup_Helper'],
            ],
            DeadRewriteChecker::corePrefixes(self::ROOT)
        );
    }

    public function testFindsRewritesOfRemovedCoreClasses(): void
    {
        $checker = new DeadRewriteChecker(
            [
                'Mage_SampleGroup_Model_Gone_Model' => 'Removed in 20.x.',
                'Mage_SampleGroup_Model_Kept_Model_Other' => 'Not the rewritten one.',
                'Mage_Other_Group_Model_Gone_Fallback' => 'Removed too.',
                'Mage_SampleGroup_Block_Gone_Block' => 'Removed as well.',
                'mage_samplegroup_helper_data' => 'Class names are case-insensitive.',
            ],
            DeadRewriteChecker::corePrefixes(self::ROOT),
        );

        $findings = $checker->checkFile(self::FIXTURE);

        self::assertSame(
            [
                ['deadRewrite', 'samplegroup/gone_model', 7],
                // No configured prefix: Mage_<Group>_Model, as core resolves it.
                ['deadRewrite', 'other_group/gone_fallback', 14],
                ['deadRewrite', 'samplegroup/gone_block', 21],
                ['deadRewrite', 'samplegroup/data', 28],
            ],
            array_map(static fn ($finding) => [$finding->kind, $finding->value, $finding->line], $findings)
        );

        self::assertSame(
            'rewrites Mage_SampleGroup_Model_Gone_Model, which no longer exists. Removed in 20.x. Foo_Bar_Model_GoneModel never runs.',
            $findings[0]->note
        );
        self::assertStringContainsString('Mage_Other_Group_Model_Gone_Fallback', $findings[1]->note);
        self::assertStringContainsString('Foo_Bar_Helper_Data never runs.', $findings[3]->note);
    }

    public function testOutputFormat(): void
    {
        $findings = (new DeadRewriteChecker(['Mage_Other_Group_Model_Gone_Fallback' => 'Removed in 20.x.']))->checkFile(self::FIXTURE);

        self::assertSame(
            self::FIXTURE . ':14: dead rewrite "other_group/gone_fallback" - rewrites Mage_Other_Group_Model_Gone_Fallback, which no longer exists. Removed in 20.x. Foo_Bar_Model_GoneFallback never runs.',
            (string) $findings[0]
        );
    }

    public function testEmptyRegistryProducesNoFindings(): void
    {
        self::assertSame([], (new DeadRewriteChecker([]))->checkFile(self::FIXTURE));
    }

    public function testCleanFileProducesNoFindings(): void
    {
        $checker = new DeadRewriteChecker(['Mage_SampleGroup_Model_Gone_Model' => 'x']);

        self::assertSame([], $checker->checkFile(__DIR__ . '/../data/config-xml/clean.xml'));
    }

    public function testUnreadableFileProducesNoFindingsInsteadOfThrowing(): void
    {
        self::assertSame([], (new DeadRewriteChecker(['a' => 'b']))->checkFile(__DIR__ . '/../data/config-xml/does-not-exist.xml'));
    }
}
