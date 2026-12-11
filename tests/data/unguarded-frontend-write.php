<?php

declare(strict_types=1);

class Foo_Bar_IndexController extends Mage_Core_Controller_Front_Action
{
    public function indexAction(): void
    {
        $connection = Mage::getSingleton('core/resource')->getConnection('core_write');
        $value = $this->getRequest()->getParam('value');
        $sql = "UPDATE foo SET a = '{$value}'";
        $connection->query($sql);
    }

    public function saveAction(): void
    {
        $model = Mage::getModel('foo/bar');
        $model->setData('a', 1);
        $model->save();
        $model->delete();
    }

    public function adapterAction(Varien_Db_Adapter_Interface $adapter): void
    {
        $adapter->insert('foo', ['a' => 1]);
    }

    public function postAction(): void
    {
        if (!$this->_validateFormKey()) {
            return;
        }

        Mage::getModel('foo/bar')->save();
    }

    public function customerAction(): void
    {
        if (!Mage::getSingleton('customer/session')->isLoggedIn()) {
            return;
        }

        Mage::getModel('foo/bar')->save();
    }

    public function readAction(Varien_Db_Adapter_Interface $adapter): void
    {
        $adapter->query('SELECT * FROM foo');
        $adapter->fetchAll('SELECT * FROM foo');
        Mage::getModel('foo/bar')->load(1);
    }

    public function helperMethod(): void
    {
        Mage::getModel('foo/bar')->save();
    }
}

class Foo_Bar_AccountController extends Mage_Customer_AccountController
{
    public function saveAction(): void
    {
        Mage::getModel('foo/bar')->save();
    }
}

class Foo_Bar_Adminhtml_ThingController extends Mage_Adminhtml_Controller_Action
{
    public function saveAction(): void
    {
        Mage::getModel('foo/bar')->save();
    }
}
