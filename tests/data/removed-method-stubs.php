<?php

declare(strict_types=1);

// Stand-ins for core classes, required by RemovedMethodRuleTest.

class Varien_Object
{
}

class Mage_Core_Model_Abstract extends Varien_Object
{
    public function getOrigData(?string $key = null): mixed
    {
        return null;
    }
}

class Mage_Catalog_Model_Resource_Product_Collection
{
    public function addPriceData(): static
    {
        return $this;
    }
}

class Foo_Bar_Model_Resource_Product_Collection extends Mage_Catalog_Model_Resource_Product_Collection
{
}
