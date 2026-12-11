<?php

declare(strict_types=1);

class Foo_Bar_Model_Thing extends Mage_Older_Model_Removed
{
    public function run(Mage_Older_Model_Collection $collection, Foo_Bar_Model_Collection $own): void
    {
        $collection->oldMethod();
        $own->oldMethod();
    }
}

// A local subclass that declares the method itself keeps the call working.
class Foo_Bar_Model_Collection extends Mage_Older_Model_Collection
{
    public function oldMethod(): void
    {
    }
}
