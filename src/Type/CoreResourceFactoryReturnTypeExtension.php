<?php

declare(strict_types=1);

namespace CoreCommerce\PHPStanOpenMage\Type;

use PhpParser\Node\Expr\StaticCall;
use PHPStan\Analyser\Scope;
use PHPStan\Reflection\MethodReflection;
use PHPStan\Type\DynamicStaticMethodReturnTypeExtension;
use PHPStan\Type\ObjectType;
use PHPStan\Type\Type;

/**
 * `Mage::getSingleton('core/resource')` and `Mage::getModel('core/resource')`
 * return Mage_Core_Model_Resource. Mage.php types both as
 * `false|Mage_Core_Model_Abstract|object`, so without this the connection
 * from getConnection() is untyped and adapter writes on it cannot be
 * recognised by openmage.directSqlOutsideResource.
 *
 * Only this one alias is resolved: it is how code outside resource models
 * gets a connection, and it needs no config.xml. For all aliases (with
 * rewrites) use macopedia/phpstan-magento1; both extensions return the same
 * type here.
 */
final class CoreResourceFactoryReturnTypeExtension implements DynamicStaticMethodReturnTypeExtension
{
    public function getClass(): string
    {
        // Mage is not autoloadable in this package, so PHPStan cannot know
        // the string names a class.
        // @phpstan-ignore return.type
        return 'Mage';
    }

    public function isStaticMethodSupported(MethodReflection $methodReflection): bool
    {
        return in_array(strtolower($methodReflection->getName()), ['getsingleton', 'getmodel'], true);
    }

    public function getTypeFromStaticMethodCall(MethodReflection $methodReflection, StaticCall $methodCall, Scope $scope): ?Type
    {
        $alias = $methodCall->getArgs()[0]->value ?? null;
        if ($alias === null) {
            return null;
        }

        $aliases = $scope->getType($alias)->getConstantStrings();
        if (count($aliases) !== 1 || $aliases[0]->getValue() !== 'core/resource') {
            return null;
        }

        return new ObjectType('Mage_Core_Model_Resource');
    }
}
