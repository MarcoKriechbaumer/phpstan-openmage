<?php

declare(strict_types=1);

namespace CoreCommerce\PHPStanOpenMage\Rules;

use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\ArrayDimFetch;
use PhpParser\Node\Expr\BinaryOp\Coalesce;
use PhpParser\Node\Expr\BooleanNot;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Expr\Isset_;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\Ternary;
use PhpParser\Node\FunctionLike;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PhpParser\Node\Stmt;
use PhpParser\Node\Stmt\ClassLike;
use PhpParser\Node\Stmt\Do_;
use PhpParser\Node\Stmt\For_;
use PhpParser\Node\Stmt\Foreach_;
use PhpParser\Node\Stmt\If_;
use PhpParser\Node\Stmt\While_;
use PHPStan\Analyser\Scope;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;

/**
 * Flags entity load() calls inside a loop (foreach, for, while, do-while).
 * In Magento 1 / OpenMage this is the classic N+1 query: iterating ids and
 * load()-ing one entity per pass. Use a collection / resource model instead.
 *
 * Only load() calls with at least one argument are reported: entity loads
 * always take an id (`->load($id)` / `->load($value, 'field')`), while
 * Varien_Data_Collection::load() is normally called without one and is not
 * an N+1 on its own.
 *
 * Only the parts of a loop that run on every pass are searched: the body,
 * plus the condition of for / while / do-while and the step expression of
 * for. The iterated expression of foreach and the init expression of for run
 * once and are not reported.
 *
 * Each call is reported by its innermost loop only. Nested loops, closures,
 * functions and classes declared inside the body are not descended into, so
 * a load() in a nested loop is not reported twice.
 *
 * A load() that only runs when a lookup map has no entry is a fallback, not
 * the main path, and is not reported: the else branch of
 * `isset($map[$id]) ? $map[$id] : ...->load($id)` (or array_key_exists()),
 * the right side of `$map[$id] ?? ...->load($id)`, and the else of an
 * `if (isset($map[$id]))`. A load() that fills the map
 * (`if (!isset($cache[$id])) { $cache[$id] = ...->load($id); }`) still runs
 * once per distinct id and is reported.
 *
 * The class keeps its original name for compatibility.
 *
 * @implements Rule<Stmt>
 */
final class NoLoadInForeachRule implements Rule
{
    public function getNodeType(): string
    {
        return Stmt::class;
    }

    public function processNode(Node $node, Scope $scope): array
    {
        $perPass = $this->perPassParts($node);
        if ($perPass === null) {
            return [];
        }

        $errors = [];
        foreach ($this->findLoadCalls($perPass) as $call) {
            $errors[] = RuleErrorBuilder::message(
                'Avoid calling load() inside a loop. Use a collection / resource model instead.'
            )
                ->identifier('openmage.loadInLoop')
                ->line($call->name->getStartLine())
                ->build();
        }

        return $errors;
    }

    /**
     * The parts of a loop that run on every pass, null for any other node.
     *
     * @return list<mixed>|null
     */
    private function perPassParts(Node $node): ?array
    {
        return match (true) {
            $node instanceof Foreach_ => [$node->stmts],
            $node instanceof For_ => [$node->cond, $node->loop, $node->stmts],
            $node instanceof While_, $node instanceof Do_ => [$node->cond, $node->stmts],
            default => null,
        };
    }

    /**
     * The parts of a loop that run once per start of the loop.
     *
     * @return list<mixed>
     */
    private function oncePerStartParts(Node $node): array
    {
        return match (true) {
            $node instanceof Foreach_ => [$node->expr],
            $node instanceof For_ => [$node->init],
            default => [],
        };
    }

    /**
     * @param Node|array<mixed> $subject
     * @return list<MethodCall>
     */
    private function findLoadCalls(Node|array $subject): array
    {
        if (is_array($subject)) {
            $calls = [];
            foreach ($subject as $item) {
                if ($item instanceof Node || is_array($item)) {
                    $calls = [...$calls, ...$this->findLoadCalls($item)];
                }
            }

            return $calls;
        }

        if ($this->perPassParts($subject) !== null) {
            // The nested loop reports its own per-pass parts; only what it
            // runs once per start still runs once per pass of this loop.
            return $this->findLoadCalls($this->oncePerStartParts($subject));
        }

        if ($subject instanceof FunctionLike || $subject instanceof ClassLike) {
            return [];
        }

        $mainPath = $this->withoutLookupFallback($subject);
        if ($mainPath !== null) {
            return $this->findLoadCalls($mainPath);
        }

        $calls = [];
        if ($subject instanceof MethodCall
            && $subject->name instanceof Identifier
            && strtolower($subject->name->toString()) === 'load'
            && $subject->getArgs() !== []
        ) {
            $calls[] = $subject;
        }

        foreach ($subject->getSubNodeNames() as $subNodeName) {
            $child = $subject->$subNodeName;
            if ($child instanceof Node || is_array($child)) {
                $calls = [...$calls, ...$this->findLoadCalls($child)];
            }
        }

        return $calls;
    }

    /**
     * For a lookup with a fallback (`isset($map[$id]) ? $map[$id] : load()`,
     * `$map[$id] ?? load()`, `if (isset($map[$id])) {} else { load(); }`),
     * the parts that run when the map has the entry; null for anything else.
     *
     * @return list<mixed>|null
     */
    private function withoutLookupFallback(Node $node): ?array
    {
        if ($node instanceof Coalesce && $node->left instanceof ArrayDimFetch) {
            return [$node->left];
        }

        if ($node instanceof Ternary && $node->if !== null) {
            return match ($this->lookupCheck($node->cond)) {
                true => [$node->cond, $node->if],
                false => [$node->cond, $node->else],
                null => null,
            };
        }

        if ($node instanceof If_ && $node->else !== null && $node->elseifs === []
            && $this->lookupCheck($node->cond) === true
        ) {
            return [$node->cond, $node->stmts];
        }

        return null;
    }

    /**
     * true for `isset($map[$key])` / `array_key_exists($key, $map)`, false
     * for their negation, null for any other condition.
     */
    private function lookupCheck(Expr $cond): ?bool
    {
        if ($cond instanceof BooleanNot) {
            $inner = $this->lookupCheck($cond->expr);

            return $inner === null ? null : !$inner;
        }

        if ($cond instanceof Isset_) {
            foreach ($cond->vars as $var) {
                if (!$var instanceof ArrayDimFetch) {
                    return null;
                }
            }

            return true;
        }

        if ($cond instanceof FuncCall
            && $cond->name instanceof Name
            && in_array($cond->name->toLowerString(), ['array_key_exists', 'key_exists'], true)
        ) {
            return true;
        }

        return null;
    }
}
