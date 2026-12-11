<?php

declare(strict_types=1);

// Stand-ins for core classes, required by CoreResourceFactoryReturnTypeExtensionTest.
// Typed like the real ones in OpenMage 20.

final class Mage
{
    /**
     * @return false|Mage_Core_Model_Abstract|object
     */
    public static function getModel($modelClass = '', $arguments = [])
    {
        return false;
    }

    /**
     * @return false|Mage_Core_Model_Abstract|object
     */
    public static function getSingleton($modelClass = '', array $arguments = [])
    {
        return false;
    }
}

class Mage_Core_Model_Resource
{
    /**
     * @return false|Varien_Db_Adapter_Interface
     */
    public function getConnection($name)
    {
        return false;
    }
}
