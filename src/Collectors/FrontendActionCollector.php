<?php

declare(strict_types=1);

namespace CoreCommerce\PHPStanOpenMage\Collectors;

use CoreCommerce\PHPStanOpenMage\Parser\AssignedExpressionsVisitor;
use CoreCommerce\PHPStanOpenMage\Rules\Concerns\ChecksDbReceiver;
use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\BinaryOp\Concat;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Identifier;
use PhpParser\Node\InterpolatedStringPart;
use PhpParser\Node\Name;
use PhpParser\Node\Scalar\InterpolatedString;
use PhpParser\Node\Scalar\String_;
use PHPStan\Analyser\Scope;
use PHPStan\Collectors\Collector;
use PHPStan\Reflection\ClassReflection;
use PHPStan\Reflection\ReflectionProvider;

/**
 * Collects database writes and access guards in the actions of frontend
 * controllers (subclasses of Mage_Core_Controller_Front_Action), for
 * UnguardedFrontendWriteRule.
 *
 * A write is save() or delete() without arguments (models), an adapter
 * insert*() / update() / delete(), or query() / exec() with SQL that starts
 * with INSERT, UPDATE, DELETE, REPLACE, TRUNCATE, ALTER, DROP or CREATE. A
 * guard is a call to _validateFormKey(), isLoggedIn() or authenticate().
 * Controllers whose own hierarchy (outside Mage_Core_Controller_*) declares
 * preDispatch() count as guarded as a whole and are skipped.
 *
 * Collected value: [class, action, 'write'|'guard', line, description].
 *
 * @implements Collector<MethodCall, array{string, string, string, int, string}>
 */
final class FrontendActionCollector implements Collector
{
    use ChecksDbReceiver;

    private const FRONT_ACTION = 'Mage_Core_Controller_Front_Action';

    private const GUARDS = ['_validateformkey', 'isloggedin', 'authenticate'];

    private const ADAPTER_WRITES = [
        'insert',
        'insertmultiple',
        'insertonduplicate',
        'insertarray',
        'insertforce',
        'insertignore',
        'update',
        'delete',
    ];

    private const SQL_EXECUTION = ['query', 'exec', 'multiquery', 'raw_query'];

    private const WRITE_SQL = '/^\s*\(?\s*(INSERT|UPDATE|DELETE|REPLACE|TRUNCATE|ALTER|DROP|CREATE)\b/i';

    /** Variables are followed through this many assignments at most. */
    private const MAX_DEPTH = 5;

    public function __construct(private ReflectionProvider $reflectionProvider)
    {
    }

    public function getNodeType(): string
    {
        return MethodCall::class;
    }

    public function processNode(Node $node, Scope $scope): ?array
    {
        if (!$node->name instanceof Identifier) {
            return null;
        }

        $function = $scope->getFunction();
        $classReflection = $scope->isInClass() ? $scope->getClassReflection() : null;
        if ($function === null || $classReflection === null
            || !str_ends_with(strtolower($function->getName()), 'action')
            || !$this->isUnguardedFrontController($classReflection)
        ) {
            return null;
        }

        $method = $node->name->toLowerString();
        $entry = static fn (string $kind, string $description): array => [
            $classReflection->getName(),
            $function->getName(),
            $kind,
            $node->name->getStartLine(),
            $description,
        ];

        if (in_array($method, self::GUARDS, true)) {
            return $entry('guard', $node->name->toString() . '()');
        }

        $args = $node->getArgs();
        if (in_array($method, ['save', 'delete'], true) && $args === []) {
            return $entry('write', $node->name->toString() . '()');
        }

        if (in_array($method, self::ADAPTER_WRITES, true)
            && $args !== []
            && $this->mayBeDbReceiver($scope->getType($node->var), true)
        ) {
            return $entry('write', 'adapter ' . $node->name->toString() . '()');
        }

        if (in_array($method, self::SQL_EXECUTION, true)
            && $args !== []
            && $this->mayBeDbReceiver($scope->getType($node->var), false)
            && $this->isWriteSql($args[0]->value, $scope)
        ) {
            return $entry('write', $node->name->toString() . '() with write SQL');
        }

        return null;
    }

    private function isUnguardedFrontController(ClassReflection $classReflection): bool
    {
        $lineage = [$classReflection->getName(), ...$classReflection->getParentClassesNames()];
        if (!in_array(self::FRONT_ACTION, $lineage, true)) {
            return false;
        }

        if (!$classReflection->hasNativeMethod('preDispatch')) {
            return true;
        }

        $declaringClass = $classReflection->getNativeMethod('preDispatch')->getDeclaringClass()->getName();

        return str_starts_with($declaringClass, 'Mage_Core_Controller_');
    }

    private function isWriteSql(Expr $sql, Scope $scope): bool
    {
        foreach ($scope->getType($sql)->getConstantStrings() as $constantString) {
            if (preg_match(self::WRITE_SQL, $constantString->getValue()) === 1) {
                return true;
            }
        }

        $leading = $this->leadingLiteral($sql, 0);

        return $leading !== null && preg_match(self::WRITE_SQL, $leading) === 1;
    }

    /**
     * The literal start of a string that is put together from parts.
     */
    private function leadingLiteral(Expr $expr, int $depth): ?string
    {
        if ($depth > self::MAX_DEPTH) {
            return null;
        }

        return match (true) {
            $expr instanceof String_ => $expr->value,
            $expr instanceof InterpolatedString => ($expr->parts[0] ?? null) instanceof InterpolatedStringPart ? $expr->parts[0]->value : null,
            $expr instanceof Concat => $this->leadingLiteral($expr->left, $depth + 1),
            $expr instanceof FuncCall => $expr->name instanceof Name
                && in_array($expr->name->toLowerString(), ['sprintf', 'vsprintf'], true)
                && isset($expr->getArgs()[0])
                    ? $this->leadingLiteral($expr->getArgs()[0]->value, $depth + 1)
                    : null,
            $expr instanceof Variable => $this->leadingLiteralOfVariable($expr, $depth),
            default => null,
        };
    }

    private function leadingLiteralOfVariable(Variable $variable, int $depth): ?string
    {
        $assigned = $variable->getAttribute(AssignedExpressionsVisitor::ATTRIBUTE);
        $first = is_array($assigned) ? ($assigned[0] ?? null) : null;

        return $first instanceof Expr ? $this->leadingLiteral($first, $depth + 1) : null;
    }
}
