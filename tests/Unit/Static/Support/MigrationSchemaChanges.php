<?php

declare(strict_types=1);

namespace Tests\Unit\Static\Support;

use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\ArrowFunction;
use PhpParser\Node\Expr\BinaryOp\Concat;
use PhpParser\Node\Expr\ClassConstFetch;
use PhpParser\Node\Expr\Closure;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Identifier;
use PhpParser\Node\InterpolatedStringPart;
use PhpParser\Node\Name;
use PhpParser\Node\Scalar\InterpolatedString;
use PhpParser\Node\Scalar\String_;
use PhpParser\Node\Stmt\Class_;
use PhpParser\NodeFinder;
use PhpParser\ParserFactory;

/**
 * Reads, from a migration's source, the indexes and constraints up() adds to tables the file did not create.
 * A value it cannot work out, such as a loop variable, reads as UNKNOWN, which never counts as a created table.
 */
final class MigrationSchemaChanges
{
    private const string UNKNOWN = 'unknown_value';

    private const string TABLE = '("?\w+"?(?:\."?\w+"?)?)';

    private const string CREATED = '/\bCREATE\s+(?:UNLOGGED\s+)?(?:TABLE|MATERIALIZED\s+VIEW)\s+(?:IF\s+NOT\s+EXISTS\s+)?' . self::TABLE . '/i';

    private const string CREATE_INDEX = '/\bCREATE\s+(?:UNIQUE\s+)?INDEX\s+(CONCURRENTLY\s+)?(?:IF\s+NOT\s+EXISTS\s+)?(?:(?!ON\s)\S+\s+)?ON\s+(?:ONLY\s+)?' . self::TABLE . '/i';

    private const string ALTER_TABLE = '/\bALTER\s+TABLE\s+(?:IF\s+EXISTS\s+)?(?:ONLY\s+)?' . self::TABLE . '\s+([^;]*)/i';

    private const string ADD_CONSTRAINT = '/^ADD\s+(?:CONSTRAINT\s+\S+\s+)?(UNIQUE|PRIMARY\s+KEY|EXCLUDE|CHECK|FOREIGN\s+KEY)\b/i';

    private const array INDEX_METHODS = ['index', 'unique', 'primary', 'fulltext', 'spatialindex', 'vectorindex', 'rawindex'];

    /** Laravel ignores online() on primary(). */
    private const array ONLINE_INDEX_METHODS = ['index', 'unique', 'fulltext', 'spatialindex', 'vectorindex', 'rawindex'];

    private const array CONSTRAINT_METHODS = ['foreign', 'constrained', 'references'];

    /** @var array<string, Expr> */
    private array $constants = [];

    /** @var array<string, true> */
    private array $created = [];

    /** @var list<string> */
    private array $blockingIndexes = [];

    /** @var list<string> */
    private array $validatedConstraints = [];

    /** @var array<string, true> the constraints added with NOT VALID, which the same migration must not validate */
    private array $notValid = [];

    private function __construct(private readonly NodeFinder $finder = new NodeFinder()) {}

    /**
     * @return array{indexes: list<string>, constraints: list<string>} the tables that get an index without
     *                                                                 CONCURRENTLY, and a check or foreign key without NOT VALID
     */
    public static function blocking(string $source): array
    {
        $changes = new self();
        $class = $changes->finder->findFirstInstanceOf(new ParserFactory()->createForHostVersion()->parse($source) ?? [], Class_::class);

        if ($class instanceof Class_) {
            $changes->readConstants($class);
            $changes->readUp($class);
        }

        return [
            'indexes' => $changes->notCreatedHere($changes->blockingIndexes),
            'constraints' => $changes->notCreatedHere($changes->validatedConstraints),
        ];
    }

    private function readConstants(Class_ $class): void
    {
        foreach ($class->getConstants() as $group) {
            foreach ($group->consts as $constant) {
                $this->constants[$constant->name->toString()] = $constant->value;
            }
        }
    }

    /** Reads up() and the methods it calls, so an index that only down() puts back is left alone. */
    private function readUp(Class_ $class): void
    {
        $waiting = ['up'];
        $read = [];

        while ($waiting !== []) {
            $name = \array_pop($waiting);
            $method = $class->getMethod($name);

            if ($method === null || isset($read[$name])) {
                continue;
            }

            $read[$name] = true;
            $this->readNodes($method->stmts ?? []);
            \array_push($waiting, ...$this->ownMethodsCalled($method->stmts ?? []));
        }
    }

    /**
     * @param array<Node> $nodes
     *
     * @return list<string>
     */
    private function ownMethodsCalled(array $nodes): array
    {
        $names = [];

        foreach ($this->finder->find($nodes, static fn(Node $node): bool => $node instanceof MethodCall || $node instanceof StaticCall) as $call) {
            $own = $call instanceof MethodCall
                ? $call->var instanceof Variable && $call->var->name === 'this'
                : $call instanceof StaticCall && self::isOwnClass($call->class);

            if ($own && $call->name instanceof Identifier) {
                $names[] = $call->name->toString();
            }
        }

        return $names;
    }

    /** @param array<Node> $nodes */
    private function readNodes(array $nodes): void
    {
        foreach ($nodes as $node) {
            $this->readNode($node);
        }
    }

    private function readNode(Node $node): void
    {
        if ($node instanceof ClassConstFetch && $this->constant($node) !== null) {
            $this->readNode($this->constant($node));

            return;
        }

        if ($node instanceof Expr && self::isText($node)) {
            $this->readSql($this->text($node));

            return;
        }

        if ($node instanceof MethodCall || $node instanceof StaticCall) {
            $this->readBlueprint($node);
        }

        foreach ($node->getSubNodeNames() as $name) {
            $child = $node->{$name};
            $this->readNodes(\array_filter(\is_array($child) ? $child : [$child], static fn(mixed $item): bool => $item instanceof Node));
        }
    }

    private function readBlueprint(MethodCall|StaticCall $call): void
    {
        $method = $call->name instanceof Identifier ? $call->name->toLowerString() : '';
        $table = $call->args[0] ?? null;
        $callback = $call->args[1] ?? null;

        if (! \in_array($method, ['create', 'table'], true) || ! $table instanceof Arg || ! $callback instanceof Arg) {
            return;
        }

        if (! $callback->value instanceof Closure && ! $callback->value instanceof ArrowFunction) {
            return;
        }

        $name = self::tableName($this->text($table->value));

        if ($method === 'create') {
            $this->created[$name] = true;

            return;
        }

        foreach ($this->blueprintChains($callback->value) as $chain) {
            // intentional: Laravel drops online() when the index is chained on a column, so only a direct index call can use it.
            if (\array_intersect(\array_slice($chain, 1), self::INDEX_METHODS) !== []
                || (\in_array($chain[0], self::INDEX_METHODS, true) && ! (\in_array($chain[0], self::ONLINE_INDEX_METHODS, true) && \in_array('online', $chain, true)))) {
                $this->blockingIndexes[] = $name;
            }

            if (\array_intersect($chain, self::CONSTRAINT_METHODS) !== [] && ! \in_array('notvalid', $chain, true)) {
                $this->validatedConstraints[] = $name;
            }
        }
    }

    /** @return list<non-empty-list<string>> the lower-case method names of each chain on a variable, in call order */
    private function blueprintChains(Closure|ArrowFunction $callback): array
    {
        $chains = [];

        foreach ($this->finder->findInstanceOf([$callback], MethodCall::class) as $call) {
            $chain = [];

            for ($link = $call; $link instanceof MethodCall; $link = $link->var) {
                \array_unshift($chain, $link->name instanceof Identifier ? $link->name->toLowerString() : self::UNKNOWN);
            }

            if ($link instanceof Variable) {
                // intentional: the outermost call is found first, so a shorter part of the same chain never replaces it.
                $chains[$link->getStartFilePos()] ??= $chain;
            }
        }

        return \array_values($chains);
    }

    private function readSql(string $sql): void
    {
        $sql = (string) \preg_replace('/--[^\n]*/', '', $sql);

        \preg_match_all(self::CREATED, $sql, $created);
        foreach ($created[1] as $table) {
            $this->created[self::tableName($table)] = true;
        }

        \preg_match_all(self::CREATE_INDEX, $sql, $indexes, \PREG_SET_ORDER);
        foreach ($indexes as [, $concurrently, $table]) {
            if ($concurrently === '') {
                $this->blockingIndexes[] = self::tableName($table);
            }
        }

        \preg_match_all(self::ALTER_TABLE, $sql, $alters, \PREG_SET_ORDER);
        foreach ($alters as [, $table, $clauses]) {
            foreach (self::clauses($clauses) as $clause) {
                $this->readAlterClause(self::tableName($table), $clause);
            }
        }
    }

    private function readAlterClause(string $table, string $clause): void
    {
        if (\preg_match(self::ADD_CONSTRAINT, $clause, $constraint) === 1) {
            $checksRows = \in_array(\mb_strtoupper($constraint[1][0]), ['C', 'F'], true);

            if ($checksRows && \preg_match('/\bNOT\s+VALID\b/i', $clause) !== 1) {
                $this->validatedConstraints[] = $table;
            } elseif ($checksRows) {
                $this->notValid[$table] = true;
            }

            if (! $checksRows && \preg_match('/\bUSING\s+INDEX\s+(?!TABLESPACE)/i', $clause) !== 1) {
                $this->blockingIndexes[] = $table;
            }

            return;
        }

        if (isset($this->notValid[$table]) && \preg_match('/^VALIDATE\s+CONSTRAINT\b/i', $clause) === 1) {
            $this->validatedConstraints[] = $table;
        }

        if (\preg_match('/^ADD\s/i', $clause) !== 1) {
            return;
        }

        if (\preg_match('/\b(?:UNIQUE|PRIMARY\s+KEY)\b/i', $clause) === 1) {
            $this->blockingIndexes[] = $table;
        }

        if (\preg_match('/\bREFERENCES\b|\bCHECK\s*\(/i', $clause) === 1) {
            $this->validatedConstraints[] = $table;
        }
    }

    /** @return list<string> the comma-separated actions of an ALTER TABLE, without the contents of quoted text */
    private static function clauses(string $actions): array
    {
        $unquoted = (string) \preg_replace("/'(?:[^']|'')*'/", "''", $actions);
        \preg_match_all('/(?:[^,()]|(\((?:[^()]|(?1))*\)))+/', $unquoted, $clauses);

        return \array_map(\trim(...), $clauses[0]);
    }

    private static function isText(Expr $expression): bool
    {
        return $expression instanceof String_
            || $expression instanceof InterpolatedString
            || $expression instanceof Concat
            || ($expression instanceof FuncCall && $expression->name instanceof Name && $expression->name->toLowerString() === 'sprintf');
    }

    private function text(Expr $expression): string
    {
        return match (true) {
            $expression instanceof String_ => $expression->value,
            $expression instanceof InterpolatedString => \implode('', \array_map(
                fn(Node $part): string => $part instanceof InterpolatedStringPart ? $part->value : ($part instanceof Expr ? $this->text($part) : self::UNKNOWN),
                $expression->parts,
            )),
            $expression instanceof Concat => $this->text($expression->left) . $this->text($expression->right),
            $expression instanceof ClassConstFetch && $this->constant($expression) !== null => $this->text($this->constant($expression)),
            $expression instanceof FuncCall && self::isText($expression) => $this->formatted($expression),
            default => self::UNKNOWN,
        };
    }

    private function formatted(FuncCall $sprintf): string
    {
        $values = [];
        foreach ($sprintf->args as $arg) {
            $values[] = $arg instanceof Arg && ! $arg->unpack ? $this->text($arg->value) : self::UNKNOWN;
        }

        $format = \array_shift($values) ?? '';
        $next = 0;

        return (string) \preg_replace_callback(
            '/%(?:(\d+)\$)?[-+ 0-9.]*([a-zA-Z%])/',
            static function (array $match) use ($values, &$next): string {
                if ($match[2] === '%') {
                    return '%';
                }

                return $values[$match[1] === '' ? $next++ : (int) $match[1] - 1] ?? self::UNKNOWN;
            },
            $format,
        );
    }

    private function constant(ClassConstFetch $fetch): ?Expr
    {
        return self::isOwnClass($fetch->class) && $fetch->name instanceof Identifier
            ? $this->constants[$fetch->name->toString()] ?? null
            : null;
    }

    private static function isOwnClass(Node $class): bool
    {
        return $class instanceof Name && \in_array($class->toLowerString(), ['self', 'static'], true);
    }

    private static function tableName(string $table): string
    {
        $name = \mb_strtolower(\str_replace('"', '', $table));

        return \str_starts_with($name, 'public.') ? \mb_substr($name, 7) : $name;
    }

    /**
     * @param list<string> $tables
     *
     * @return list<string>
     */
    private function notCreatedHere(array $tables): array
    {
        return \array_values(\array_unique(\array_filter(
            $tables,
            fn(string $table): bool => $table === self::UNKNOWN || ! isset($this->created[$table]),
        )));
    }
}
