<?php

declare(strict_types=1);

class Foo_Bar_Model_Resource_Report extends Mage_Core_Model_Resource_Db_Abstract
{
    public function loadTotals(): array
    {
        $adapter = $this->_getReadAdapter();

        return $adapter->fetchAll('SELECT * FROM sales_order');
    }
}
