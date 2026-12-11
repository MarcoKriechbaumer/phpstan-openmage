<?php

declare(strict_types=1);

// Stand-ins for core classes, required by UnguardedFrontendWriteRuleTest.

abstract class Mage_Core_Controller_Varien_Action
{
    public function preDispatch()
    {
    }

    protected function _validateFormKey()
    {
        return true;
    }
}

class Mage_Core_Controller_Front_Action extends Mage_Core_Controller_Varien_Action
{
    public function preDispatch()
    {
    }
}

class Mage_Adminhtml_Controller_Action extends Mage_Core_Controller_Varien_Action
{
}

class Mage_Customer_AccountController extends Mage_Core_Controller_Front_Action
{
    public function preDispatch()
    {
    }
}
