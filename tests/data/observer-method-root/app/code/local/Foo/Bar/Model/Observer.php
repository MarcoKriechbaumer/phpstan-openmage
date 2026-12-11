<?php

class Foo_Bar_Model_Observer extends Foo_Bar_Model_ParentObserver
{
    // public function commentedOut($observer)
    /* public function alsoCommentedOut($observer) */

    public function ownMethod($observer)
    {
    }

    public function &MixedCaseMethod($observer)
    {
    }

    protected function protectedMethod($observer)
    {
    }
}
