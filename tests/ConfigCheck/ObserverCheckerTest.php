<?php

declare(strict_types=1);

namespace CoreCommerce\PHPStanOpenMage\Tests\ConfigCheck;

use CoreCommerce\PHPStanOpenMage\ConfigCheck\ObserverChecker;
use PHPUnit\Framework\TestCase;

final class ObserverCheckerTest extends TestCase
{
    private const FIXTURE = __DIR__ . '/../data/config-xml/module-with-dead-observers.xml';

    public function testReadsCoreModelPrefixes(): void
    {
        self::assertSame(
            ['samplegroup' => 'Mage_SampleGroup_Model'],
            ObserverChecker::coreModelPrefixes(__DIR__ . '/../data/observer-root')
        );
    }

    public function testFindsObserversOfRemovedEventsAndRemovedMethods(): void
    {
        $checker = new ObserverChecker(
            ['removed_sample_event' => 'Gone in 20.x.'],
            [
                'Mage_SampleGroup_Model_Observer::removedMethod' => 'Removed in 20.x.',
                'Mage_OtherGroup_Model_Event_Observer::removedMethod' => 'Removed too.',
                'Mage_Other_Group_Model_Event_Observer::removedMethod' => 'Removed as well.',
            ],
            ObserverChecker::coreModelPrefixes(__DIR__ . '/../data/observer-root'),
        );

        $findings = $checker->checkFile(self::FIXTURE);

        self::assertSame(
            [
                ['removedEvent', 'removed_sample_event', 7],
                ['removedObserverMethod', 'Mage_SampleGroup_Model_Observer::removedMethod', 18],
                // No configured prefix: Mage_<Group>_Model, as core resolves it.
                ['removedObserverMethod', 'Mage_Other_Group_Model_Event_Observer::REMOVEDMETHOD', 22],
                ['removedObserverMethod', 'Mage_SampleGroup_Model_Observer::removedMethod', 38],
            ],
            array_map(static fn ($finding) => [$finding->kind, $finding->value, $finding->line], $findings)
        );

        self::assertSame('observer "foo_bar_removed_event" never runs. Gone in 20.x.', $findings[0]->note);
        self::assertSame('observer "foo_bar_alias_fallback" never runs. Removed as well.', $findings[2]->note);
    }

    public function testEmptyRegistriesProduceNoFindings(): void
    {
        self::assertSame([], (new ObserverChecker([], []))->checkFile(self::FIXTURE));
    }

    public function testCleanFileProducesNoFindings(): void
    {
        $checker = new ObserverChecker(['removed_sample_event' => 'x'], ['Mage_SampleGroup_Model_Observer::removedMethod' => 'x']);

        self::assertSame([], $checker->checkFile(__DIR__ . '/../data/config-xml/clean.xml'));
    }

    public function testUnreadableFileProducesNoFindingsInsteadOfThrowing(): void
    {
        self::assertSame([], (new ObserverChecker(['a' => 'b'], []))->checkFile(__DIR__ . '/../data/config-xml/does-not-exist.xml'));
    }
}
