<?php

declare(strict_types=1);

function lookupWithFallback(array $ids, array $map): void
{
    foreach ($ids as $id) {
        $item = isset($map[$id]) ? $map[$id] : Mage::getModel('foo/bar')->load($id);
        $item = !isset($map[$id]) ? Mage::getModel('foo/bar')->load($id) : $map[$id];
        $item = array_key_exists($id, $map) ? $map[$id] : Mage::getModel('foo/bar')->load($id);
        $item = $map[$id] ?? Mage::getModel('foo/bar')->load($id);

        if (isset($map[$id])) {
            $item = $map[$id];
        } else {
            $item = Mage::getModel('foo/bar')->load($id);
        }
    }
}

function stillReported(array $ids, array $cache, $product): void
{
    foreach ($ids as $id) {
        if (!isset($cache[$id])) {
            $cache[$id] = Mage::getModel('foo/bar')->load($id);
        }

        $item = isset($product) ? $product : Mage::getModel('foo/bar')->load($id);
        $item = isset($cache[$id]) ? Mage::getModel('foo/bar')->load($id) : null;
        $item = $product ?? Mage::getModel('foo/bar')->load($id);
    }
}
