<?php

declare(strict_types=1);

namespace CoreCommerce\PHPStanOpenMage\Parser;

use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\ArrowFunction;
use PhpParser\Node\Expr\Assign;
use PhpParser\Node\Expr\AssignOp\Concat;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\FunctionLike;
use PhpParser\NodeVisitorAbstract;

/**
 * Lets rules see how a variable was built: every read of a local variable
 * gets the expressions last assigned to it in the same function, in source
 * order (`$sql = '...'` starts a new list, `$sql .= '...'` appends).
 *
 * Control flow is ignored on purpose: an assignment in one branch of an `if`
 * counts for the code after the whole `if` as well. That is good enough to
 * see whether an SQL string was put together from variables.
 */
final class AssignedExpressionsVisitor extends NodeVisitorAbstract
{
    public const ATTRIBUTE = 'openmageAssignedExpressions';

    /** @var array<string, list<Expr>> */
    private array $current = [];

    /** @var list<array<string, list<Expr>>> */
    private array $outer = [];

    public function beforeTraverse(array $nodes): ?array
    {
        $this->current = [];
        $this->outer = [];

        return null;
    }

    public function enterNode(Node $node): ?Node
    {
        if ($node instanceof FunctionLike) {
            $this->outer[] = $this->current;
            if (!$node instanceof ArrowFunction) {
                // Closures and functions start with their own variables;
                // arrow functions see the enclosing ones by value.
                $this->current = [];
            }

            return null;
        }

        if ($node instanceof Variable && is_string($node->name) && isset($this->current[$node->name])) {
            $node->setAttribute(self::ATTRIBUTE, $this->current[$node->name]);
        }

        return null;
    }

    public function leaveNode(Node $node): ?Node
    {
        if ($node instanceof FunctionLike) {
            $this->current = array_pop($this->outer) ?? [];

            return null;
        }

        // Recorded on leave, so the right-hand side of `$sql = $sql . 'x'`
        // still sees the previous value.
        if ($node instanceof Assign && $node->var instanceof Variable && is_string($node->var->name)) {
            $this->current[$node->var->name] = [$node->expr];
        } elseif ($node instanceof Concat && $node->var instanceof Variable && is_string($node->var->name)) {
            $this->current[$node->var->name][] = $node->expr;
        }

        return null;
    }
}
