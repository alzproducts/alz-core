<?php

declare(strict_types=1);

namespace App\DevTools\PHPStan\Rules\Support;

use PhpParser\Node;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\NullsafeMethodCall;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PhpParser\Node\Stmt\Break_;
use PhpParser\Node\Stmt\ClassLike;
use PhpParser\Node\Stmt\ClassMethod;
use PhpParser\Node\Stmt\Continue_;
use PhpParser\Node\Stmt\Expression;
use PhpParser\Node\Stmt\If_;
use PhpParser\Node\Stmt\Return_;

/**
 * Counts the database writes each method of a class can make outside a transaction, read from its AST. A call to another
 * method of the class counts as one write when that method writes: the method itself answers for the rest. A write in a
 * loop counts once, because the loops here commit each batch by itself on purpose.
 */
final class UntransactedWrites
{
    private const array TRANSACTION_METHODS = ['transact', 'transaction'];

    private const array WRITE_METHODS = [
        // EloquentGateway, DatabaseGateway and AbstractEloquentRepository
        'upsertone', 'upsertmany', 'batchupsertmany', 'insertmany', 'insertone', 'updatewhere', 'updatewhereall',
        'deletewhere', 'deletewhereall', 'deletewhereallbetween', 'deletewherein', 'deletewherenotin',
        'deletewhereinandnotin', 'reconcilewherenotin', 'reconciledelete', 'runsql', 'savemany', 'savemanybulk',
        // Eloquent and the query builder
        'save', 'savequietly', 'saveorfail', 'update', 'updatequietly', 'updateorcreate', 'updateorinsert', 'insert',
        'insertorignore', 'insertgetid', 'insertusing', 'upsert', 'create', 'createquietly', 'forcecreate', 'firstorcreate',
        'createorfirst', 'delete', 'deletequietly', 'forcedelete', 'destroy', 'truncate', 'increment', 'decrement',
        'incrementeach', 'decrementeach', 'updatefrom', 'insertorignoreusing', 'insertreturning', 'insertorignorereturning',
        'fillandinsert', 'fillandinsertorignore', 'fillandinsertgetid', 'incrementorcreate', 'forcecreatequietly',
        'affectingstatement', 'statement', 'unprepared',
    ];

    /** @var array<string, ClassMethod> by lower-case name */
    private array $methods = [];

    /** @var array<string, int> */
    private array $writes = [];

    /** @var array<string, list<string>> each method's callers outside a transaction, by lower-case name */
    private array $callersOutside = [];

    /** @var array<string, true> */
    private array $called = [];

    public function __construct(ClassLike $class)
    {
        foreach ($class->getMethods() as $method) {
            $this->methods[$method->name->toLowerString()] = $method;
        }

        foreach ($this->methods as $name => $method) {
            $this->recordCalls($name, $method->stmts ?? [], false);
        }
    }

    /**
     * @return list<ClassMethod>
     */
    public function methodsWithSeveral(): array
    {
        return \array_values(\array_filter(
            $this->methods,
            fn(ClassMethod $method, string $name): bool => $this->writesOf($name) > 1 && ! $this->alwaysInTransaction($name),
            \ARRAY_FILTER_USE_BOTH,
        ));
    }

    /**
     * @param list<string> $path the methods already being followed, which a recursive call would repeat
     */
    private function alwaysInTransaction(string $name, array $path = []): bool
    {
        if (($this->methods[$name] ?? null)?->isPrivate() !== true || ! isset($this->called[$name])) {
            return false;
        }

        return \array_all(
            $this->callersOutside[$name] ?? [],
            fn(string $caller): bool => \in_array($caller, $path, true) || $this->alwaysInTransaction($caller, [...$path, $name]),
        );
    }

    /**
     * @param array<Node> $nodes
     */
    private function recordCalls(string $caller, array $nodes, bool $inTransaction): void
    {
        foreach ($nodes as $node) {
            $own = $this->ownMethod($node);

            if ($own !== null) {
                $this->called[$own] = true;

                if (! $inTransaction) {
                    $this->callersOutside[$own][] = $caller;
                }
            }

            $this->recordCalls($caller, self::children($node), $inTransaction || self::isTransaction($node));
        }
    }

    private function writesOf(string $name): int
    {
        if (! isset($this->writes[$name])) {
            // intentional: set first, so a method that calls itself ends here.
            $this->writes[$name] = 0;
            $this->writes[$name] = $this->mostWrites($this->methods[$name]->stmts ?? []);
        }

        return $this->writes[$name];
    }

    /**
     * @param array<Node> $nodes
     *
     * @return int the most writes any one path through the nodes makes
     */
    private function mostWrites(array $nodes): int
    {
        $left = 0;
        $running = 0;

        foreach ($nodes as $node) {
            if ($node instanceof If_) {
                $running += $this->mostWrites([$node->cond]);
                [$leaving, $carryingOn] = $this->writesInBranches($node);
                $left = \max($left, $running + $leaving);
                $running += $carryingOn;
            } else {
                $running += $this->writesIn($node);
            }
        }

        return \max($left, $running);
    }

    /**
     * @return array{int, int} the most writes a branch that leaves the block makes, and one that carries on
     */
    private function writesInBranches(If_ $if): array
    {
        $leaving = 0;
        $carryingOn = 0;

        foreach ([$if, ...$if->elseifs, ...($if->else === null ? [] : [$if->else])] as $branch) {
            $writes = $this->mostWrites($branch->stmts);

            if (self::leaves($branch->stmts)) {
                $leaving = \max($leaving, $writes);
            } else {
                $carryingOn = \max($carryingOn, $writes);
            }
        }

        return [$leaving, $carryingOn];
    }

    private function writesIn(Node $node): int
    {
        if (self::isTransaction($node)) {
            // intentional: each transaction commits by itself, so a write after it can still fail alone.
            return \min(1, $this->mostWrites(self::children($node)));
        }

        $own = $this->ownMethod($node);

        if ($own !== null) {
            return \min(1, $this->writesOf($own)) + $this->mostWrites(self::children($node));
        }

        return (self::isWrite($node) ? 1 : 0) + $this->mostWrites(self::children($node));
    }

    /**
     * @param array<Node> $branch
     */
    private static function leaves(array $branch): bool
    {
        $last = \array_last($branch);

        return $last instanceof Return_ || $last instanceof Continue_ || $last instanceof Break_
            || ($last instanceof Expression && $last->expr instanceof Node\Expr\Throw_);
    }

    private function ownMethod(Node $node): ?string
    {
        $isOwn = match (true) {
            $node instanceof MethodCall => $node->var instanceof Variable && $node->var->name === 'this',
            $node instanceof StaticCall => $node->class instanceof Name && \in_array($node->class->toLowerString(), ['self', 'static'], true),
            default => false,
        };
        $name = self::calledName($node);

        return $isOwn && $name !== null && isset($this->methods[$name]) ? $name : null;
    }

    private static function isTransaction(Node $node): bool
    {
        return \in_array(self::calledName($node), self::TRANSACTION_METHODS, true);
    }

    private static function isWrite(Node $node): bool
    {
        return \in_array(self::calledName($node), self::WRITE_METHODS, true);
    }

    private static function calledName(Node $node): ?string
    {
        return ($node instanceof MethodCall || $node instanceof NullsafeMethodCall || $node instanceof StaticCall) && $node->name instanceof Identifier
            ? $node->name->toLowerString()
            : null;
    }

    /**
     * @return list<Node>
     */
    private static function children(Node $node): array
    {
        $children = [];

        // intentional: a node's public properties are its sub-nodes.
        foreach (\get_object_vars($node) as $child) {
            foreach (\is_array($child) ? $child : [$child] as $item) {
                if ($item instanceof Node) {
                    $children[] = $item;
                }
            }
        }

        return $children;
    }
}
