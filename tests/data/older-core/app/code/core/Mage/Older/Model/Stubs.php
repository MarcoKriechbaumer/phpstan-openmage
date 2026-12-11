<?php

declare(strict_types=1);

// Core classes of an installed release older than the one that removed them
// (or their method): the files live under app/code/core.

class Mage_Older_Model_Removed
{
}

class Mage_Older_Model_Collection
{
    public function oldMethod(): void
    {
    }
}
