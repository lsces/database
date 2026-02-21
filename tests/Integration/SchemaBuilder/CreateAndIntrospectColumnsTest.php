<?php

/**
 * @copyright (c) 2026 Greg Roach <greg@subaqua.co.uk>
 * @license GPL-3.0-or-later
 */

declare(strict_types=1);

namespace Fisharebest\TestDatabase\Integration\SchemaBuilder;

use Fisharebest\Database\Adaptors\AdaptorInterface;
use Fisharebest\Database\DB;
use Fisharebest\Database\Schema\ColumnInterface;
use Fisharebest\Database\Schema\Table;
use Fisharebest\Database\Schema\UnsupportedType;
use Fisharebest\Database\Validator;
use Fisharebest\TestDatabase\Integration\AbstractIntegrationTestCase;
use PDO;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;

use function get_class;

#[CoversNothing]
class CreateAndIntrospectColumnsTest extends AbstractIntegrationTestCase
{
    public function setUp(): void
    {
        $adaptor = $this->adaptor();
        $tables  = $adaptor->introspectSchema()->sortByForeignKeyDependencies()->getTables();

        foreach (array_reverse($tables) as $table) {
            $sql = sprintf('DROP TABLE %s', $adaptor->quote($table->getName()));
            $adaptor->connection()->exec(sql: $sql);
        }
    }

    /**
     * @return array<int, array<int, ColumnInterface>>
     */
    public static function columnProvider(): array
    {
        return [
            [DB::integer(name: 'i1')],
            [DB::integer(name: 'i2')->notNull()],
            [DB::integer(name: 'i3')->default(default: 123)],
            [DB::integer(name: 'i4')->notNull()->default(default: 123)],
            [DB::float(name: 'f1')],
            [DB::float(name: 'f2')->notNull()],
            [DB::float(name: 'f3')->default(default: 1.23)],
            [DB::float(name: 'f4')->notNull()->default(default: 1.23)],
            [DB::varchar(name: 'v1', length: 32)],
            [DB::varchar(name: 'v2', length: 32)->notNull()],
            [DB::varchar(name: 'v3', length: 32)->default(default: 'foo')],
            [DB::varchar(name: 'v4', length: 32)->notNull()->default(default: 'foo')],
            [DB::text(name: 't1')],
            [DB::text(name: 't2')->notNull()],
            [DB::datetime(name: 'd1')],
            [DB::datetime(name: 'd2')->notNull()],
        ];
    }

    #[DataProvider('columnProvider')]
    public function testCanIntrospectColumnAndGetSameTypeBack(ColumnInterface $column): void
    {
        $adaptor = $this->adaptor();
        $table   = DB::table(name: 'foo', columns: [$column]);
        $sql     = $adaptor->createTableSQL(table: $table);
        $adaptor->connection()->exec(sql: (string) $sql);

        $tables = $adaptor->introspectSchema()->getTables();
        self::assertCount(1, $tables);

        $columns = $tables[0]->getColumns();
        self::assertCount(1, $columns);

        $message = get_class($column) . ' does not match ' . get_class($columns[0]);

        if ($columns[0] instanceof UnsupportedType) {
            $message .= ' - ' . $columns[0]->getType();
        }

        self::assertSame(get_class($column), get_class($columns[0]), $message);
        self::assertTrue($column->equals(other: $columns[0]));
    }

    public function testCanCreateFullSchemaWithAllComponents(): void
    {
        $user = DB::table(
            name: 'user',
            columns: [
                DB::integer(name: 'id')->autoIncrement()->notNull(),
                DB::varchar(name: 'email', length: 255)->notNull(),
                DB::varchar(name: 'name', length: 255)->notNull(),
                DB::integer(name: str_repeat('a', 31)),
            ],
            primary_key: DB::primaryKey(columns: ['id']),
            indexes: [
                DB::unique(name: 'email_ux1', columns: ['email']),
                DB::index(name: 'email_ix1', columns: ['name']),
            ],
        );

        $post = DB::table(
            name: 'details',
            columns: [
                // ID fields
                DB::integer(name: 'id')->autoIncrement()->notNull(),
                // Integers
                DB::integer(name: 'i1'),
                DB::integer(name: 'i2')->default(default: 123),
                DB::integer(name: 'i3')->notNull(),
                DB::integer(name: 'i4')->notNull()->default(default: 123),
                // Floats
                DB::float(name: 'f1'),
                DB::float(name: 'f2')->default(default: 1.23),
                DB::float(name: 'f3')->notNull(),
                DB::float(name: 'f4')->notNull()->default(default: 1.23),
                // Text
                DB::text(name: 't1'),
                DB::text(name: 't2')->notNull(),
                // Timestamp
                DB::datetime(name: 'ts1'),
                DB::datetime(name: 'ts2')->notNull(),
                // Varchar
                DB::varchar(name: 'v1', length: 32),
                DB::varchar(name: 'v2', length: 32)->default(default: 'foo'),
                DB::varchar(name: 'v3', length: 32)->notNull(),
                DB::varchar(name: 'v4', length: 32)->notNull()->default(default: 'foo'),
            ],
            primary_key: DB::primaryKey(columns: ['id']),
            indexes: [
                DB::index(name: 'ix1', columns: ['i1', 'i2', 'i3', 'i4']),
                DB::unique(name: 'ux1', columns: ['f1', 'f2', 'f3', 'f4']),
            ],
            foreign_keys: [
                DB::foreignKey(name: 'fk1', columns: ['i1'], foreign_table: 'user', foreign_columns: ['id']),
            ],
        );

        $schema = DB::schema(tables: [$user, $post])
            ->withPrefix(prefix: '_')
            ->sortByForeignKeyDependencies();

        $validator = new Validator();
        $validator->validateSchema(schema: $schema);

        $adaptor = $this->adaptor(prefix: '_');

        foreach ($schema->getTables() as $table) {
            foreach ($adaptor->createTableSQL(table: $table) as $statement) {
                $adaptor->connection()->exec(sql: $statement);
            }
        }
    }

    public function testIntrospectionRespectsTablePrefixesAndSortsTablesByName(): void
    {
        $adaptor = $this->adaptor(prefix: 'pfx_');

        foreach (['foo_pfx_', 'pfx_foo', 'pfx_bar', 'pfxfoo'] as $name) {
            $sql = sprintf('CREATE TABLE %s (id INTEGER)', $adaptor->quote(name: $name));
            $adaptor->connection()->exec(sql: $sql);
        }

        $tables      = $adaptor->introspectSchema()->getTables();
        $table_names = array_map(static fn (Table $table): string => $table->getName(), $tables);

        self::assertSame(['pfx_bar', 'pfx_foo'], $table_names);
    }

    public function tearDown(): void
    {
        DB::disconnect();
    }

    protected function adaptor(string $prefix = ''): AdaptorInterface
    {
        $dsn      = getenv('DSN');
        $username = getenv('USERNAME');
        $password = getenv('PASSWORD');

        self::assertIsString($dsn);
        self::assertIsString($username);
        self::assertIsString($password);

        DB::disconnect();

        $pdo = $this->createPdo($dsn, $username, $password);

        if ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite') {
            $pdo->exec('PRAGMA foreign_keys = ON');
        }

        DB::attach($pdo, $prefix);

        return DB::connection()->adaptor();
    }
}
