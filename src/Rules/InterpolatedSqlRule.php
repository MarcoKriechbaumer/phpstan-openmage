<?php

declare(strict_types=1);

namespace CoreCommerce\PHPStanOpenMage\Rules;

use CoreCommerce\PHPStanOpenMage\Parser\AssignedExpressionsVisitor;
use CoreCommerce\PHPStanOpenMage\Rules\Concerns\ChecksDbReceiver;
use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\BinaryOp\Concat;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\NullsafeMethodCall;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Expr\Ternary;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Identifier;
use PhpParser\Node\InterpolatedStringPart;
use PhpParser\Node\Name;
use PhpParser\Node\Scalar\InterpolatedString;
use PhpParser\PrettyPrinter\Standard;
use PHPStan\Analyser\Scope;
use PHPStan\Reflection\ReflectionProvider;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;
use PHPStan\Type\BooleanType;
use PHPStan\Type\FloatType;
use PHPStan\Type\IntegerType;
use PHPStan\Type\Type;
use PHPStan\Type\TypeCombinator;
use PHPStan\Type\UnionType;

/**
 * Flags SQL that is put together from non-constant values by interpolation
 * (`"... WHERE id = {$id}"`), concatenation (`'... = ' . $id`) or
 * sprintf(), instead of binding them with `?` placeholders. This is where
 * SQL injection happens, so it is reported separately from
 * openmage.directSqlOutsideResource, and also inside resource models.
 *
 * Checked arguments: the SQL of query(), exec(), prepare() and the fetch*()
 * methods, the condition of where() / orWhere() / having() / orHaving(), the
 * join condition of join*(), and the string `$where` of an adapter's
 * update() / delete(). When the argument is a local variable, the
 * expressions assigned to it in the same function are checked.
 *
 * A part counts as safe when its type is a constant, a number or a numeric
 * string (`(int) $id`, an `int` parameter, a class constant), or when it is
 * the result of quote() / quoteInto() / quoteIdentifier(), a table name
 * helper (getTable() and friends), an adapter SQL builder (getCheckSql(),
 * getConcatSql(), ...), a select used as a subquery, or implode() over
 * such values. Anything
 * else is reported, including table names held in untyped variables: the
 * rule cannot tell them from user input.
 *
 * @implements Rule<MethodCall>
 */
final class InterpolatedSqlRule implements Rule
{
    use ChecksDbReceiver;

    /** Method => index of the SQL argument. */
    private const SQL_ARGUMENT = [
        'query' => 0,
        'exec' => 0,
        'prepare' => 0,
        'multiquery' => 0,
        'raw_query' => 0,
        'raw_fetchrow' => 0,
        'fetchall' => 0,
        'fetchrow' => 0,
        'fetchone' => 0,
        'fetchcol' => 0,
        'fetchpairs' => 0,
        'fetchassoc' => 0,
        'where' => 0,
        'orwhere' => 0,
        'having' => 0,
        'orhaving' => 0,
        'join' => 1,
        'joininner' => 1,
        'joinleft' => 1,
        'joinright' => 1,
        'joinfull' => 1,
    ];

    /**
     * Models have update() and delete() too, so their `$where` only counts
     * on a receiver known to be an adapter.
     */
    private const ADAPTER_ONLY_SQL_ARGUMENT = [
        'update' => 2,
        'delete' => 1,
    ];

    private const SAFE_CALLS = [
        'quote',
        'quoteinto',
        'quoteidentifier',
        'quotetableas',
        'quotecolumnas',
        'gettable',
        'gettablename',
        'getmaintable',
        'getvaluetable',
        'getidfieldname',
        'getentityidfield',
    ];

    private const BUILDER_FUNCTIONS = ['sprintf', 'vsprintf'];

    private const JOIN_FUNCTIONS = ['implode', 'join'];

    /** Variables are followed through this many assignments at most. */
    private const MAX_DEPTH = 5;

    public function __construct(private ReflectionProvider $reflectionProvider)
    {
    }

    public function getNodeType(): string
    {
        return MethodCall::class;
    }

    public function processNode(Node $node, Scope $scope): array
    {
        if (!$node->name instanceof Identifier) {
            return [];
        }

        $method = strtolower($node->name->toString());
        $knownAdapterOnly = isset(self::ADAPTER_ONLY_SQL_ARGUMENT[$method]);
        $position = self::SQL_ARGUMENT[$method] ?? self::ADAPTER_ONLY_SQL_ARGUMENT[$method] ?? null;
        if ($position === null || $node->isFirstClassCallable()) {
            return [];
        }

        $sql = $node->getArgs()[$position]->value ?? null;
        if ($sql === null || !$this->mayBeDbReceiver($scope->getType($node->var), $knownAdapterOnly)) {
            return [];
        }

        $part = $this->findUnsafePart($sql, $scope, 0);
        if ($part === null) {
            return [];
        }

        return [
            RuleErrorBuilder::message(sprintf(
                'SQL passed to %s() is built from %s, which is not a constant, a number or a quoted value. '
                . 'Bind it with a ? placeholder instead of interpolating or concatenating it.',
                $node->name->toString(),
                $this->describe($part)
            ))
                ->identifier('openmage.interpolatedSql')
                ->line($node->name->getStartLine())
                ->build(),
        ];
    }

    /**
     * The first non-safe part the SQL string is built from, or null when it
     * is not built in a way this rule can see (a parameter, a method result).
     */
    private function findUnsafePart(Expr $sql, Scope $scope, int $depth): ?Expr
    {
        if ($depth > self::MAX_DEPTH) {
            return null;
        }

        if ($sql instanceof Variable) {
            foreach ($this->assignedExpressions($sql) as $assigned) {
                $part = $this->findUnsafePart($assigned, $scope, $depth + 1);
                if ($part !== null) {
                    return $part;
                }
            }

            return null;
        }

        if ($sql instanceof Ternary) {
            return $this->findUnsafePart($sql->if ?? $sql->cond, $scope, $depth)
                ?? $this->findUnsafePart($sql->else, $scope, $depth);
        }

        foreach ($this->buildingParts($sql) ?? [] as $part) {
            if (!$this->isSafePart($part, $scope, $depth)) {
                return $part;
            }
        }

        return null;
    }

    /**
     * The values an SQL string is put together from, null if the expression
     * does not put a string together.
     *
     * @return list<Expr>|null
     */
    private function buildingParts(Expr $expr): ?array
    {
        if ($expr instanceof InterpolatedString) {
            $parts = [];
            foreach ($expr->parts as $part) {
                if (!$part instanceof InterpolatedStringPart) {
                    $parts[] = $part;
                }
            }

            return $parts;
        }

        if ($expr instanceof Concat) {
            return [...($this->buildingParts($expr->left) ?? [$expr->left]), ...($this->buildingParts($expr->right) ?? [$expr->right])];
        }

        if ($expr instanceof FuncCall
            && $expr->name instanceof Name
            && in_array($expr->name->toLowerString(), self::BUILDER_FUNCTIONS, true)
            && !$expr->isFirstClassCallable()
        ) {
            $parts = [];
            foreach ($expr->getArgs() as $arg) {
                $parts[] = $arg->value;
            }

            return $parts;
        }

        return null;
    }

    private function isSafePart(Expr $part, Scope $scope, int $depth): bool
    {
        if ($this->isSafeType($scope->getType($part))) {
            return true;
        }

        if ($depth > self::MAX_DEPTH) {
            return false;
        }

        if (($part instanceof MethodCall || $part instanceof NullsafeMethodCall || $part instanceof StaticCall)
            && $part->name instanceof Identifier
            && $this->isSafeCall($part->name->toLowerString())
        ) {
            return true;
        }

        if ($part instanceof FuncCall
            && $part->name instanceof Name
            && in_array($part->name->toLowerString(), self::JOIN_FUNCTIONS, true)
            && !$part->isFirstClassCallable()
        ) {
            $pieces = $part->getArgs()[1]->value ?? $part->getArgs()[0]->value ?? null;

            return $pieces !== null && $this->isSafeType($scope->getType($pieces)->getIterableValueType());
        }

        if ($part instanceof Ternary) {
            return $this->isSafePart($part->if ?? $part->cond, $scope, $depth) && $this->isSafePart($part->else, $scope, $depth);
        }

        if ($part instanceof Variable) {
            $assigned = $this->assignedExpressions($part);
            if ($assigned === []) {
                return false;
            }

            foreach ($assigned as $expr) {
                if (!$this->isSafePart($expr, $scope, $depth + 1)) {
                    return false;
                }
            }

            return true;
        }

        $parts = $this->buildingParts($part);
        if ($parts === null) {
            return false;
        }

        foreach ($parts as $inner) {
            if (!$this->isSafePart($inner, $scope, $depth)) {
                return false;
            }
        }

        return true;
    }

    /**
     * Quoting, table names, and the adapter's SQL builders (getCheckSql(),
     * getConcatSql(), getIfNullSql(), ...), whose result is SQL by design.
     */
    private function isSafeCall(string $lowerName): bool
    {
        return in_array($lowerName, self::SAFE_CALLS, true)
            || (str_starts_with($lowerName, 'get') && str_ends_with($lowerName, 'sql'));
    }

    private function isSafeType(Type $type): bool
    {
        $type = TypeCombinator::removeNull($type);

        // A select used as a subquery.
        $classNames = $type->getObjectClassNames();
        if ($classNames !== [] && $type->isObject()->yes()
            && array_filter($classNames, fn (string $className): bool => !$this->isSelectClass($className)) === []
        ) {
            return true;
        }

        return $type->isConstantScalarValue()->yes()
            || $type->isNumericString()->yes()
            || (new UnionType([new IntegerType(), new FloatType(), new BooleanType()]))->isSuperTypeOf($type)->yes();
    }

    private function isSelectClass(string $className): bool
    {
        if (in_array($className, ['Zend_Db_Select', 'Varien_Db_Select'], true)) {
            return true;
        }

        return $this->reflectionProvider->hasClass($className)
            && in_array('Zend_Db_Select', $this->reflectionProvider->getClass($className)->getParentClassesNames(), true);
    }

    /**
     * @return list<Expr>
     */
    private function assignedExpressions(Variable $variable): array
    {
        $assigned = $variable->getAttribute(AssignedExpressionsVisitor::ATTRIBUTE);

        return is_array($assigned) ? array_values(array_filter($assigned, static fn ($expr): bool => $expr instanceof Expr)) : [];
    }

    private function describe(Expr $part): string
    {
        $printed = (new Standard())->prettyPrintExpr($part);
        if (strlen($printed) > 60) {
            $printed = substr($printed, 0, 57) . '...';
        }

        return $printed;
    }
}
