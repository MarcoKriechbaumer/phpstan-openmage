<?php

declare(strict_types=1);

function loadHardcodedStoreConfig(): void
{
    $value = Mage::getStoreConfig('some/config/path', 3);
}

function loadDefaultScopeConfig(): void
{
    $value = Mage::getStoreConfig('some/config/path', 0);
}
