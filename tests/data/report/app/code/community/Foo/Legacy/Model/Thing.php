<?php

class Foo_Legacy_Model_Thing extends Foo_Legacy_Model_Unknown
{
    public function run($ids)
    {
        foreach ($ids as $id) {
            Mage::getModel('foo/bar')->load($id);
        }
    }
}
