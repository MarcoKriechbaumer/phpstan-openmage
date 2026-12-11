<?php

declare(strict_types=1);

function loadRemovedAlias(): void
{
    $model = Mage::getModel('some/removed_alias');
}
