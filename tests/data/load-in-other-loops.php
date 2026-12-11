<?php

declare(strict_types=1);

function whileFetch(Zend_Db_Statement_Interface $statement): void
{
    while ($row = $statement->fetch()) {
        Mage::getModel('catalog/product')->load($row['entity_id']);
    }
}

function forLoop(array $ids): void
{
    for ($i = 0, $product = Mage::getModel('catalog/product')->load($ids[0]); $i < count($ids); $i++) {
        $product->load($ids[$i]);
    }
}

function doWhile(array $ids): void
{
    do {
        $order = Mage::getModel('sales/order')->load(array_shift($ids));
    } while ($ids !== [] && $order->getId());
}

function conditionRunsEveryPass(Mage_Sales_Model_Order $order, int $id): void
{
    while (!$order->load($id)->getId()) {
        $id++;
    }
}

function innerForeachInsideWhile(array $groups): void
{
    while ($ids = array_shift($groups)) {
        foreach ($ids as $id) {
            Mage::getModel('catalog/product')->load($id);
        }
    }
}
