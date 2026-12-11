<?php

declare(strict_types=1);

namespace CoreCommerce\PHPStanOpenMage\Tests\Rules;

use CoreCommerce\PHPStanOpenMage\Rules\RemovedClassRule;
use PHPStan\Rules\Rule;
use PHPStan\Testing\RuleTestCase;

/**
 * @extends RuleTestCase<RemovedClassRule>
 */
final class RemovedClassRuleTest extends RuleTestCase
{
    protected function getRule(): Rule
    {
        // A project-provided shim for one of the registry classes.
        require_once __DIR__ . '/../data/removed-class-shim.php';
        require_once __DIR__ . '/../data/older-core/app/code/core/Mage/Older/Model/Stubs.php';

        return new RemovedClassRule(
            [
                'Mage_Removed_Class' => 'Use Mage_New_Class instead.',
                'Mage_Removed_Interface' => 'Use Mage_New_Interface instead.',
                'Mage_Removed_Exception' => 'Use Mage_Core_Exception instead.',
                'Mage_Shimmed_Class' => 'Use Mage_New_Class instead.',
                'Mage_Older_Model_Removed' => 'Removed in 20.17.0.',
            ],
            $this->createReflectionProvider(),
        );
    }

    public function testDetectsEveryKindOfClassReference(): void
    {
        $class = 'Class "Mage_Removed_Class" was removed from OpenMage core. Use Mage_New_Class instead.';
        $interface = 'Class "Mage_Removed_Interface" was removed from OpenMage core. Use Mage_New_Interface instead.';
        $exception = 'Class "Mage_Removed_Exception" was removed from OpenMage core. Use Mage_Core_Exception instead.';

        $this->analyse([__DIR__ . '/../data/removed-class.php'], [
            [$class, 7],      // new
            [$interface, 10], // implements
            [$class, 10],     // extends
            [$class, 12],     // nullable property type
            [$class, 14],     // union return type
            [$class, 14],     // parameter type
            [$class, 16],     // instanceof
            [$class, 17],     // static call
            [$exception, 27], // catch
            [$class, 33],     // class constant fetch
            [$interface, 37], // interface extends
        ]);
    }

    public function testClassThatTheProjectStillProvidesIsNotReported(): void
    {
        $this->analyse([__DIR__ . '/../data/removed-class-shimmed.php'], []);
    }

    public function testClassTheInstalledCoreStillHasIsReported(): void
    {
        $this->analyse([__DIR__ . '/../data/older-core-usage.php'], [
            ['Class "Mage_Older_Model_Removed" was removed from OpenMage core. Removed in 20.17.0.', 5],
        ]);
    }
}
