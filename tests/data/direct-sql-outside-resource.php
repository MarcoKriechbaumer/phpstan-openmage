<?php

declare(strict_types=1);

class Foo_Bar_Model_Report
{
    public function loadTotals(): array
    {
        $adapter = Mage::getSingleton('core/resource')->getConnection('core_read');

        return $adapter->fetchAll('SELECT * FROM sales_order');
    }

    public function typedAdapter(Varien_Db_Adapter_Interface $adapter): array
    {
        return $adapter->fetchAll('SELECT * FROM sales_order');
    }

    public function unrelatedQueryIsNotReported(\DOMXPath $xpath): void
    {
        $xpath->query('//config');
    }

    public function callChain(Varien_Db_Adapter_Interface $adapter): array
    {
        return $adapter
            ->fetchAll('SELECT * FROM sales_order');
    }
}
