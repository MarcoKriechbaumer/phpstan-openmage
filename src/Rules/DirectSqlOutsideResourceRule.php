<?php

declare(strict_types=1);

namespace CoreCommerce\PHPStanOpenMage\Rules;

use CoreCommerce\PHPStanOpenMage\Rules\Concerns\ChecksDbReceiver;
use PhpParser\Node;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Identifier;
use PHPStan\Analyser\Scope;
use PHPStan\Reflection\ReflectionProvider;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;

/**
 * Flags direct Zend_Db_Adapter (or raw PDO) calls (query/fetchAll/fetchRow/fetchOne/
 * fetchCol/fetchPairs/fetchAssoc; on a receiver known to be an adapter also
 * prepare/exec and the insert/update/delete writes) made from outside a
 * resource model or resource collection class. Data access in OpenMage belongs in
 * *_Model_Resource_* / *_Model_Resource_Collection_* classes, accessed
 * through the collection API from Blocks, Models and Helpers; reaching for
 * the adapter directly from those layers bypasses EAV handling, event
 * dispatch, and store-scope filtering that the collection layer provides.
 *
 * Known limitation: OpenMage's autoloader is not Composer-based, so PHPStan
 * can usually not resolve the full class hierarchy of a Magento core class
 * during analysis (Mage_Core_Model_Resource_Db_Abstract and friends are
 * typically not reflectable). Rather than silently doing nothing in that
 * situation, this rule falls back to OpenMage's own naming convention:
 * a class is treated as "resource-ish" (and therefore exempt) if its own
 * name or any reflectable parent class name matches
 * `_Resource_`, `_Resource$`, `Resource_Db_Abstract`,
 * `Resource_Db_Collection_Abstract`, or `Varien_Data_Collection_Db`.
 * This intentionally trades a small amount of precision for a check that
 * works without a fully autoloadable Magento core on the analysis path.
 * If your resource classes follow a different naming scheme, adjust the
 * pattern via a project-level PHPStan config in your own module, or exclude
 * the finding via a baseline entry.
 *
 * Result statements are not adapter calls: fetchAll() on a Zend_Db / PDO
 * statement, or chained onto the query() that produced it, is the second
 * half of a call that is reported once already (or deliberately not at all).
 *
 * @implements Rule<MethodCall>
 */
final class DirectSqlOutsideResourceRule implements Rule
{
    use ChecksDbReceiver;

    private const SQL_METHODS = [
        'query',
        'fetchall',
        'fetchrow',
        'fetchone',
        'fetchcol',
        'fetchpairs',
        'fetchassoc',
    ];

    /**
     * Writes, prepared statements and raw execution. Models have delete(),
     * update() etc. too, so these only count on a receiver that is known to
     * be a DB adapter or PDO connection, never on an unknown type.
     */
    private const KNOWN_ADAPTER_METHODS = [
        'prepare',
        'exec',
        'multiquery',
        'raw_query',
        'raw_fetchrow',
        'insert',
        'insertmultiple',
        'insertonduplicate',
        'insertarray',
        'insertforce',
        'insertignore',
        'update',
        'delete',
    ];

    private const STATEMENT_CLASS_PATTERN = '/^(Zend_Db_Statement|Varien_Db_Statement|PDOStatement$)/';

    private const RESOURCE_CLASS_PATTERN = '/(_Resource_|_Resource$|Resource_Db_Abstract|Resource_Db_Collection_Abstract|Varien_Data_Collection_Db)/';

    public function getNodeType(): string
    {
        return MethodCall::class;
    }

    public function processNode(Node $node, Scope $scope): array
    {
        if (!$node instanceof MethodCall || !$node->name instanceof Identifier) {
            return [];
        }

        $method = strtolower($node->name->toString());
        $knownAdapterOnly = in_array($method, self::KNOWN_ADAPTER_METHODS, true);
        if (!$knownAdapterOnly && !in_array($method, self::SQL_METHODS, true)) {
            return [];
        }

        if ($method !== 'query' && $this->isStatementFetch($node->var, $scope)) {
            return [];
        }

        if (!$this->mayBeDbReceiver($scope->getType($node->var), $knownAdapterOnly)) {
            return [];
        }

        if ($this->isInsideResourceClass($scope)) {
            return [];
        }

        return [
            RuleErrorBuilder::message(sprintf(
                'Direct adapter call %s() outside a resource model / resource collection class. '
                . 'Use a collection or resource model instead of querying the adapter directly.',
                $node->name->toString()
            ))
                ->identifier('openmage.directSqlOutsideResource')
                ->line($node->name->getStartLine())
                ->build(),
        ];
    }

    public function __construct(private ReflectionProvider $reflectionProvider)
    {
    }

    private function isStatementFetch(Node\Expr $receiver, Scope $scope): bool
    {
        if ($receiver instanceof MethodCall
            && $receiver->name instanceof Identifier
            && strtolower($receiver->name->toString()) === 'query'
        ) {
            return true;
        }

        $classNames = $scope->getType($receiver)->getObjectClassNames();
        if ($classNames === []) {
            return false;
        }

        foreach ($classNames as $className) {
            if (!$this->isStatementClass($className)) {
                return false;
            }
        }

        return true;
    }

    private function isStatementClass(string $className): bool
    {
        if (preg_match(self::STATEMENT_CLASS_PATTERN, $className) === 1) {
            return true;
        }

        if (!$this->reflectionProvider->hasClass($className)) {
            return false;
        }

        $classReflection = $this->reflectionProvider->getClass($className);
        foreach ([...$classReflection->getParentClassesNames(), ...array_keys($classReflection->getInterfaces())] as $relatedName) {
            if (preg_match(self::STATEMENT_CLASS_PATTERN, $relatedName) === 1) {
                return true;
            }
        }

        return false;
    }

    private function isInsideResourceClass(Scope $scope): bool
    {
        $classReflection = $scope->isInClass() ? $scope->getClassReflection() : null;
        if ($classReflection === null) {
            // Not inside a class at all (plain script, cron entry point, ...).
            // Out of scope for this heuristic: too ambiguous to call either way.
            return true;
        }

        if (preg_match(self::RESOURCE_CLASS_PATTERN, $classReflection->getName()) === 1) {
            return true;
        }

        try {
            foreach ($classReflection->getParentClassesNames() as $parentClassName) {
                if (preg_match(self::RESOURCE_CLASS_PATTERN, $parentClassName) === 1) {
                    return true;
                }
            }
        } catch (\Throwable) {
            // Parent class not reflectable (common for Mage core classes that
            // aren't on the Composer autoload path) - fall through to the
            // own-name check result already computed above.
        }

        return false;
    }
}
