<?php

declare(strict_types=1);

class Foo_Bar_Model_Resource extends Mage_Shimmed_Class
{
    public function create(): Mage_Shimmed_Class
    {
        return new Mage_Shimmed_Class();
    }
}
