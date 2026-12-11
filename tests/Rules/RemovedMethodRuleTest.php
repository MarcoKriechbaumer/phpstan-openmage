<?php

declare(strict_types=1);

namespace CoreCommerce\PHPStanOpenMage\Tests\Rules;

use CoreCommerce\PHPStanOpenMage\Rules\RemovedMethodRule;
use PHPStan\Rules\Rule;
use PHPStan\Testing\RuleTestCase;

/**
 * @extends RuleTestCase<RemovedMethodRule>
 */
final class RemovedMethodRuleTest extends RuleTestCase
{
    protected function getRule(): Rule
    {
        // Stand-ins for the core classes, so the receivers are reflectable.
        require_once __DIR__ . '/../data/removed-method-stubs.php';
        require_once __DIR__ . '/../data/older-core/app/code/core/Mage/Older/Model/Stubs.php';

        return new RemovedMethodRule(
            [
                'Mage_Catalog_Model_Resource_Product_Collection::addMinimalPrice' => 'Use addPriceData().',
                'Varien_Object::getOrigData' => 'Moved to Mage_Core_Model_Abstract.',
                'Mage_Not_Loaded_Class::oldMethod' => 'Gone.',
                'Mage_Older_Model_Collection::oldMethod' => 'Removed in 20.17.0.',
            ],
            $this->createReflectionProvider(),
        );
    }

    public function testDetectsCallsToRemovedMethods(): void
    {
        $this->analyse([__DIR__ . '/../data/removed-method.php'], [
            [
                'Method Mage_Catalog_Model_Resource_Product_Collection::addMinimalPrice() was removed from OpenMage core. Use addPriceData().',
                16,
            ],
            [
                'Method Mage_Catalog_Model_Resource_Product_Collection::addMinimalPrice() was removed from OpenMage core. Use addPriceData().',
                17,
            ],
            [
                'Method Varien_Object::getOrigData() was removed from OpenMage core. Moved to Mage_Core_Model_Abstract.',
                18,
            ],
            [
                'Method Mage_Not_Loaded_Class::oldMethod() was removed from OpenMage core. Gone.',
                19,
            ],
        ]);
    }

    public function testMethodTheInstalledCoreStillDeclaresIsReported(): void
    {
        $this->analyse([__DIR__ . '/../data/older-core-usage.php'], [
            ['Method Mage_Older_Model_Collection::oldMethod() was removed from OpenMage core. Removed in 20.17.0.', 9],
        ]);
    }
}
