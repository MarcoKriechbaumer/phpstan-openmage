<?php

class Acme_Old_Model_Thing
{
    public function run($ids)
    {
        foreach ($ids as $id) {
            Mage::getModel('foo/bar')->load($id);
        }
    }
}
