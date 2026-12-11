<?php

declare(strict_types=1);

class Foo_Bar_Helper_Report
{
    public function chainedOnSelect(Varien_Db_Select $select): array
    {
        return $select->query()->fetchAll();
    }

    public function chainedOnAdapter(Varien_Db_Adapter_Interface $adapter): array
    {
        return $adapter->query('SELECT 1')->fetchAll();
    }

    public function typedStatement(Zend_Db_Statement_Interface $statement): array
    {
        return $statement->fetchAll();
    }

    public function pdoStatement(\PDOStatement $statement): array
    {
        return $statement->fetchAll();
    }

    public function rawPdo(\PDO $pdo): array
    {
        return $pdo->query('SELECT 1')->fetchAll();
    }
}
