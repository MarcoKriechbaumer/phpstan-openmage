<?php

declare(strict_types=1);

class Foo_Bar_Helper_Connection
{
    public function update($table, $col, $value, $id): void
    {
        $resource = Mage::getSingleton('core/resource');
        $connection = $resource->getConnection('core_write');
        $connection->update($table, [$col => $value], ['id = ?' => $id]);

        Mage::getModel('core/resource')->getConnection('core_write')->delete($table);
    }

    public function otherAliasesStayUnresolved(string $alias): void
    {
        Mage::getSingleton('catalog/product')->getConnection('core_write')->delete('foo');
        Mage::getSingleton($alias)->getConnection('core_write')->delete('foo');
    }
}
