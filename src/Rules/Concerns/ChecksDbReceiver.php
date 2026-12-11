<?php

declare(strict_types=1);

namespace CoreCommerce\PHPStanOpenMage\Rules\Concerns;

use PHPStan\Type\Constant\ConstantBooleanType;
use PHPStan\Type\Type;
use PHPStan\Type\TypeCombinator;

/**
 * Shared by DirectSqlOutsideResourceRule and InterpolatedSqlRule: decides
 * whether the receiver of a call may be a DB adapter, select or PDO object.
 * The using class provides `ReflectionProvider $reflectionProvider`.
 */
trait ChecksDbReceiver
{
    private static string $dbClassPattern = '/^(Zend_Db_|Varien_Db_|Magento_Db_|PDO$)/';

    /**
     * Mage_Core_Model_Resource::getConnection() is typed
     * `false|Varien_Db_Adapter_Interface`. A union with a non-object member
     * has no object class names at all, which would hide the adapter.
     */
    private function withoutFailureValues(Type $type): Type
    {
        return TypeCombinator::removeNull(TypeCombinator::remove($type, new ConstantBooleanType(false)));
    }

    /**
     * @param bool $knownDbOnly true: only a receiver known to be a DB class
     *                          counts; false: an unknown receiver counts too
     */
    private function mayBeDbReceiver(Type $type, bool $knownDbOnly): bool
    {
        $classNames = $this->withoutFailureValues($type)->getObjectClassNames();
        if ($classNames === []) {
            // mixed, unknown class or non-object: nothing to go on.
            return !$knownDbOnly;
        }

        foreach ($classNames as $className) {
            if (preg_match(self::$dbClassPattern, $className) === 1) {
                return true;
            }

            if (!$this->reflectionProvider->hasClass($className)) {
                if ($knownDbOnly) {
                    continue;
                }

                return true;
            }

            $classReflection = $this->reflectionProvider->getClass($className);
            $related = [...$classReflection->getParentClassesNames(), ...array_keys($classReflection->getInterfaces())];
            foreach ($related as $relatedName) {
                if (preg_match(self::$dbClassPattern, $relatedName) === 1) {
                    return true;
                }
            }
        }

        return false;
    }
}
