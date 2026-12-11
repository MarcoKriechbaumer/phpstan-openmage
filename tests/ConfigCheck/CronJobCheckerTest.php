<?php

declare(strict_types=1);

namespace CoreCommerce\PHPStanOpenMage\Tests\ConfigCheck;

use CoreCommerce\PHPStanOpenMage\ConfigCheck\CronJobChecker;
use CoreCommerce\PHPStanOpenMage\ConfigCheck\ObserverChecker;
use PHPUnit\Framework\TestCase;

final class CronJobCheckerTest extends TestCase
{
    private const FIXTURE = __DIR__ . '/../data/config-xml/module-with-dead-cron-jobs.xml';

    private function _checker(): CronJobChecker
    {
        return new CronJobChecker(
            ['Mage_SampleGroup_Model_Gone' => 'Class gone in 20.x.'],
            ['foo_bar/removed_model' => 'Alias gone in 20.x.'],
            [
                'Mage_SampleGroup_Model_Observer::removedMethod' => 'Method gone in 20.x.',
                'Mage_Other_Group_Model_Event_Observer::removedMethod' => 'Method gone too.',
            ],
            ObserverChecker::coreModelPrefixes(__DIR__ . '/../data/observer-root'),
        );
    }

    public function testFindsCronJobsWithRemovedModelsAndMethods(): void
    {
        $findings = $this->_checker()->checkFile(self::FIXTURE);

        self::assertSame(
            [
                ['cronClass', 'foo_bar/removed_model', 7],
                ['cronClass', 'samplegroup/gone', 11],
                ['cronMethod', 'Mage_SampleGroup_Model_Observer::removedMethod', 15],
                ['cronMethod', 'Mage_Other_Group_Model_Event_Observer::REMOVEDMETHOD', 31],
            ],
            array_map(static fn ($finding) => [$finding->kind, $finding->value, $finding->line], $findings)
        );

        self::assertSame('cron job "foo_bar_removed_alias" never runs. Alias gone in 20.x.', $findings[0]->note);
        self::assertSame('cron job "foo_bar_removed_class" never runs. Class gone in 20.x.', $findings[1]->note);
        self::assertSame('cron job "foo_bar_always_removed_method" never runs. Method gone too.', $findings[3]->note);
    }

    public function testEmptyRegistriesProduceNoFindings(): void
    {
        self::assertSame([], (new CronJobChecker([], [], []))->checkFile(self::FIXTURE));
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
