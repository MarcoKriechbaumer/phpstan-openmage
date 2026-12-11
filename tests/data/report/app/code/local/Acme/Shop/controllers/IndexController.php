<?php

class Acme_Shop_IndexController extends Mage_Core_Controller_Front_Action
{
    public function saveAction()
    {
        Mage::getModel('acme_shop/item')->save();
        parent::missingMethod();
    }
}
