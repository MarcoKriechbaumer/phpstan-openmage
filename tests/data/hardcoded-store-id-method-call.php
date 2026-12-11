<?php

declare(strict_types=1);

function loadHardcodedStore(): void
{
    $store = Mage::app()->getStore(3);
}

function loadDefaultScope(): void
{
    $store = Mage::app()->getStore(0);
}
