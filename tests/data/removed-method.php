<?php

declare(strict_types=1);

/**
 * @param Mage_Not_Loaded_Class $notLoaded
 */
function callRemovedMethods(
    Mage_Catalog_Model_Resource_Product_Collection $collection,
    Foo_Bar_Model_Resource_Product_Collection $ownCollection,
    Varien_Object $object,
    Mage_Core_Model_Abstract $model,
    $notLoaded,
    mixed $unknown,
): void {
    $collection->addMinimalPrice();
    $ownCollection->ADDMINIMALPRICE();
    $object->getOrigData('sku');
    $notLoaded->oldMethod();

    $collection->addPriceData();  // still exists
    $model->getOrigData('sku');   // moved down to Mage_Core_Model_Abstract, still valid here
    $unknown->addMinimalPrice();  // mixed receiver: no guessing by name
}
