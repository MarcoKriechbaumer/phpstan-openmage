<?php

declare(strict_types=1);

function instantiateRemovedClass(): void
{
    $obj = new Mage_Removed_Class();
}

class Foo_Bar_Model_Extending extends Mage_Removed_Class implements Mage_Removed_Interface
{
    private ?Mage_Removed_Class $property = null;

    public function typed(Mage_Removed_Class $param): Mage_Removed_Class|false
    {
        if ($param instanceof Mage_Removed_Class) {
            return Mage_Removed_Class::create();
        }

        return false;
    }

    public function caught(): void
    {
        try {
            $this->typed(new Mage_Kept_Class());
        } catch (Mage_Removed_Exception $e) {
        }
    }

    public function constant(): string
    {
        return Mage_Removed_Class::SOME_CONSTANT;
    }
}

interface Foo_Bar_Model_Contract extends Mage_Removed_Interface
{
}
