<?php

declare(strict_types=1);

class Foo_Bar_Helper_Writer
{
    public function adapterWrites(Varien_Db_Adapter_Interface $adapter): void
    {
        $adapter->insert('foo', ['a' => 1]);
        $adapter->insertOnDuplicate('foo', ['a' => 1]);
        $adapter->update('foo', ['a' => 2], ['id = ?' => 1]);
        $adapter->delete('foo', ['id = ?' => 1]);
        $adapter->prepare('SELECT 1');
    }

    public function pdo(\PDO $pdo): void
    {
        $statement = $pdo->prepare('SELECT 1 WHERE a = ?');
        $statement->execute([1]);
        $statement->fetchAll();
        $pdo->exec('DELETE FROM foo');
    }

    /**
     * @param false|Varien_Db_Adapter_Interface $connection as returned by Mage_Core_Model_Resource::getConnection()
     */
    public function connectionOrFalse($connection, ?\PDO $pdo): void
    {
        $connection->update('foo', ['a' => 2], ['id = ?' => 1]);
        $pdo->exec('DELETE FROM foo');
    }

    public function modelsAreNotAdapters(Mage_Catalog_Model_Product $product, $unknown): void
    {
        $product->delete();
        $unknown->update();
        $unknown->insert();
    }
}
