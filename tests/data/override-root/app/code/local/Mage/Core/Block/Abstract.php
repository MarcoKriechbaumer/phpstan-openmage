<?php

// Local compatibility override that re-adds htmlEscape(), but not urlEscape().
abstract class Mage_Core_Block_Abstract extends Mage_Core_Block_Abstract_Original
{
    public function htmlEscape($data, $allowedTags = null)
    {
        return $this->escapeHtml($data, $allowedTags);
    }
}
