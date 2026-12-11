<?php

declare(strict_types=1);

namespace CoreCommerce\PHPStanOpenMage\Rules;

/**
 * Whether a file belongs to the OpenMage core an upgrade replaces
 * (app/code/core, lib/Varien, lib/Mage), wherever the installation lives
 * (shop root or vendor/openmage/magento-lts).
 */
final class CoreFile
{
    public static function isCore(?string $file): bool
    {
        if ($file === null) {
            return false;
        }

        return preg_match('#/(app/code/core|lib/Varien|lib/Mage)/#', str_replace('\\', '/', $file)) === 1;
    }
}
