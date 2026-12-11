<?php

declare(strict_types=1);

function badLoad(array $ids): void
{
    $product = Mage::getModel('catalog/product');

    foreach ($ids as $id) {
        $product->load($id);
        echo $product->getName();
    }
}

function nestedLoops(array $groups): void
{
    $product = Mage::getModel('catalog/product');

    foreach ($groups as $ids) {
        foreach ($ids as $id) {
            $product->load($id);
        }
    }
}

function collectionLoadIsNotReported(array $stores): void
{
    foreach ($stores as $store) {
        Mage::getResourceModel('catalog/product_collection')->addStoreFilter($store)->load();
    }
}

function closureInsideLoopIsNotReported(array $ids): void
{
    foreach ($ids as $id) {
        $callback = static fn ($product) => $product->load($id);
    }
}

function loadInChain(array $ids): void
{
    foreach ($ids as $id) {
        $item = Mage::getModel('foo/bar')
            ->load($id);
    }
}
