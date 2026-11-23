<?php

/**
 * @copyright (c) 2026 Greg Roach <greg@subaqua.co.uk>
 * @license GPL-3.0-or-later
 */

declare(strict_types=1);

namespace Fisharebest\TestDatabase\Unit;

use Fisharebest\Database\Connection;
use Fisharebest\Database\ConnectionInterface;
use Fisharebest\Database\DB;
use Fisharebest\Database\Exceptions\ForeignKeyCycle;
use Fisharebest\Database\Exceptions\QueryException;
use Fisharebest\Database\Query\CaseValue;
use Fisharebest\Database\Query\Clauses\ColumnJoinCondition;
use Fisharebest\Database\Query\Clauses\CommonTableExpression;
use Fisharebest\Database\Query\Clauses\JoinClause;
use Fisharebest\Database\Query\Clauses\UnionClause;
use Fisharebest\Database\Query\HavingClauses\RawHavingClause;
use Fisharebest\Database\Query\Grammar\SqliteGrammar;
use Fisharebest\Database\Query\JoinType;
use Fisharebest\Database\Query\QueryBuilder;
use Fisharebest\Database\Query\RawExpression;
use Fisharebest\Database\Query\SearchedCaseExpression;
use Fisharebest\Database\Query\SimpleCaseExpression;
use Fisharebest\Database\Query\UnionType;
use Fisharebest\Database\Query\WhereClauses\RawWhereClause;
use Fisharebest\Database\Schema\Schema;
use Fisharebest\Database\Schema\Table;
use Fisharebest\TestDatabase\AbstractTestCase;
use InvalidArgumentException;
use LogicException;
use PDOException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use stdClass;

#[CoversClass(Connection::class)]
#[CoversClass(ForeignKeyCycle::class)]
#[CoversClass(QueryException::class)]
#[CoversClass(CommonTableExpression::class)]
#[CoversClass(JoinClause::class)]
#[CoversClass(QueryBuilder::class)]
#[CoversClass(RawExpression::class)]
#[CoversClass(SearchedCaseExpression::class)]
#[CoversClass(SimpleCaseExpression::class)]
#[CoversClass(Schema::class)]
#[CoversClass(Table::class)]
class ListContractsTest extends AbstractTestCase
{
    /**
     * @return iterable<string, array{string, int|string}>
     */
    public static function invalidLists(): iterable
    {
        foreach (['columns', 'joins', 'wheres', 'groups', 'havings', 'orders', 'unions', 'ctes'] as $name) {
            yield 'query ' . $name => [$name, 'key'];
        }

        yield 'schema tables' => ['tables', 2];
        yield 'table columns' => ['table columns', 'key'];
        yield 'table indexes' => ['table indexes', 2];
        yield 'table foreign keys' => ['table foreign keys', 'key'];
        yield 'cycle tables' => ['cycle tables', 'key'];
        yield 'raw bindings' => ['raw bindings', 2];
        yield 'cte columns' => ['cte columns', 'key'];
    }

    #[DataProvider('invalidLists')]
    public function testInvalidListsAreRejected(string $field, int|string $key): void
    {
        $connection = DB::connection();
        $grammar = $connection->grammar();
        $table = DB::table(name: 'test');
        $query = DB::query();

        $this->expectException(InvalidArgumentException::class);

        match ($field) {
            'columns' => new QueryBuilder($connection, $grammar, columns: [$key => 'id']),
            'joins' => new QueryBuilder($connection, $grammar, joins: [$key => new JoinClause('t', JoinType::Inner)]),
            'wheres' => new QueryBuilder($connection, $grammar, wheres: [$key => new RawWhereClause('1=1')]),
            'groups' => new QueryBuilder($connection, $grammar, groups: [$key => 'id']),
            'havings' => new QueryBuilder($connection, $grammar, havings: [$key => new RawHavingClause('1=1')]),
            'orders' => new QueryBuilder($connection, $grammar, orders: [$key => DB::ascending('id')]),
            'unions' => new QueryBuilder(
                $connection,
                $grammar,
                unions: [$key => new UnionClause($query, UnionType::All)],
            ),
            'ctes' => new QueryBuilder(
                $connection,
                $grammar,
                ctes: [$key => new CommonTableExpression('c', $query, null, false)],
            ),
            'tables' => new Schema(tables: [$key => $table]),
            'table columns' => new Table('t', [$key => DB::integer('id')], null, [], []),
            'table indexes' => new Table('t', [], null, [$key => DB::index('i', ['id'])], []),
            'table foreign keys' => new Table('t', [], null, [], [$key => DB::foreignKey('f', ['id'], 't', ['id'])]),
            'cycle tables' => new ForeignKeyCycle([$key => $table]),
            'raw bindings' => new RawExpression('?', [$key => 1]),
            'cte columns' => new CommonTableExpression('c', $query, [$key => 'id'], false),
            default => throw new LogicException('Unknown field'),
        };
    }

    public function testConnectionRejectsNonListBindings(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageExact('Bindings must be a list.');

        /** @phpstan-ignore argument.type */
        DB::connection()->selectOne('SELECT ?', ['value' => 1]);
    }

    public function testAssociativePredicateValuesAndBindings(): void
    {
        $query = DB::query('test')
            ->select('*')
            ->whereIn('a', ['first' => 1, 4 => 2])
            ->whereNotIn('b', ['first' => 3, 5 => 4])
            ->whereRaw('c = ?', ['value' => 5])
            ->havingRaw('COUNT(*) > ?', ['value' => 6])
            ->orHavingRaw('COUNT(*) < ?', ['value' => 7]);

        self::assertSame([1, 2, 3, 4, 5, 6, 7], $query->getBindings());
        self::assertStringContainsString('"a" IN (?, ?)', $query->toSql());
        self::assertStringContainsString('"b" NOT IN (?, ?)', $query->toSql());
    }

    public function testAssociativeCasesAndJoinConditions(): void
    {
        $connection = DB::connection();
        $grammar = $connection->grammar();
        $simple = new SimpleCaseExpression('status', ['first' => [new CaseValue('a'), new CaseValue('b')]]);
        $searched = new SearchedCaseExpression(
            $connection,
            $grammar,
            ['first' => [DB::query()->whereEqual('status', 'a'), new CaseValue('b')]],
        );
        $condition = new ColumnJoinCondition('a.id', 'b.id');
        $join = new JoinClause('b', JoinType::Inner, ['first' => $condition]);

        self::assertSame(['a', 'b'], $simple->getBindings());
        self::assertSame(['a', 'b'], $searched->getBindings());
        self::assertSame(['first' => $condition], $join->conditions);
        self::assertStringContainsString('CASE', $simple->compile($grammar));
        self::assertStringContainsString('CASE', $searched->compile($grammar));
    }

    public function testQueryExceptionAcceptsAssociativeBindings(): void
    {
        $exception = new QueryException('SELECT ?', ['value' => 1], new PDOException('error'));

        self::assertSame(['value' => 1], $exception->bindings);
    }

    public function testNamedVariadicColumnsAreNormalised(): void
    {
        $query = DB::query('test')->select(first: 'a', second: 'b')->groupBy(first: 'a', second: 'b');

        self::assertSame(['a', 'b'], $query->getColumns());
        self::assertSame(['a', 'b'], $query->getGroups());
    }

    public function testGetNormalisesConnectionResults(): void
    {
        $row = new stdClass();
        $connection = $this->createStub(ConnectionInterface::class);
        $connection->method('select')->willReturn([2 => $row]);
        $query = new QueryBuilder(connection: $connection, grammar: new SqliteGrammar());

        self::assertSame([$row], $query->select('id')->get());
    }
}
