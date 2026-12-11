<?php

declare(strict_types=1);

function interpolatedSql_interpolated(Varien_Db_Adapter_Interface $adapter, $productId, string $sku): void
{
    $adapter->fetchAll("SELECT * FROM foo WHERE entity_id = {$productId}");
    $adapter->query('UPDATE foo SET sku = \'' . $sku . '\'');
    $adapter->fetchOne(sprintf('SELECT 1 FROM foo WHERE sku = "%s"', $sku));
}

function interpolatedSql_builtInVariable(Varien_Db_Adapter_Interface $adapter, array $conditions, $limit): void
{
    $sql = 'DELETE FROM foo WHERE 1';
    $sql .= ' AND ' . implode(' AND ', $conditions);
    $adapter->query($sql);

    $query = "SELECT * FROM foo LIMIT {$limit}";
    $statement = $adapter->prepare($query);
}

function interpolatedSql_selectConditions(Varien_Db_Select $select, $storeId): void
{
    $select->joinLeft(['b' => 'bar'], "b.store_id = {$storeId} AND b.id = a.id", []);
    $select->where('a.store_id = ' . $storeId);
}

function interpolatedSql_adapterWhereString(Varien_Db_Adapter_Interface $adapter, $id, Mage_Catalog_Model_Product $product): void
{
    $adapter->update('foo', ['a' => 1], "id = {$id}");
    $adapter->delete('foo', 'id = ' . $id);
    $product->delete("id = {$id}");
}

function interpolatedSql_safe(Varien_Db_Adapter_Interface $adapter, Varien_Db_Select $select, int $id, $mixed, array $ids, string $table, $resource): void
{
    $orderTable = 'sales_flat_order';
    $adapter->fetchAll("SELECT * FROM {$orderTable} WHERE entity_id = (SELECT max(entity_id) FROM {$orderTable})");
    $adapter->fetchAll('SELECT * FROM foo WHERE id = ' . $id);
    $adapter->fetchAll('SELECT * FROM foo WHERE id = ' . (int) $mixed);
    $adapter->fetchAll('SELECT * FROM foo WHERE sku = ' . $adapter->quote($mixed));
    $adapter->fetchAll('SELECT * FROM ' . $resource->getTable('foo/bar') . ' WHERE id = ?', [$mixed]);
    $adapter->fetchAll('SELECT * FROM foo WHERE id IN (' . implode(',', array_map('intval', $ids)) . ')');
    $placeholders = implode(',', array_fill(0, count($ids), '?'));
    $adapter->fetchAll("SELECT * FROM foo WHERE sku IN ({$placeholders})", $ids);
    $adapter->fetchAll($select);
    $adapter->fetchAll($table);
    $select->where('a.id = ?', $mixed);
    $select->joinInner(['b' => 'bar'], 'b.id = a.id', []);
    $select->where($adapter->quoteInto('a.sku = ?', $mixed) . ' OR a.id = ' . $id);
    $select->where('a.value = ' . $adapter->getCheckSql('a.x IS NULL', '0', 'a.x'));
    $adapter->fetchAll('SELECT * FROM (' . $select . ') AS t');
}

function interpolatedSql_unrelatedReceivers(\DOMXPath $xpath, $id): void
{
    $xpath->query("//item[@id='{$id}']");
}

function interpolatedSql_callChain(Varien_Db_Select $select, $storeId): void
{
    $select
        ->from(['a' => 'foo'])
        ->joinLeft(['b' => 'bar'], "b.store_id = {$storeId}", [])
        ->where('a.id = ' . $storeId);
}
