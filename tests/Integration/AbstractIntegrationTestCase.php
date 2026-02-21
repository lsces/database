<?php

/**
 * @copyright (c) 2026 Greg Roach <greg@subaqua.co.uk>
 * @license GPL-3.0-or-later
 */

declare(strict_types=1);

namespace Fisharebest\TestDatabase\Integration;

use Fisharebest\Database\DB;
use Fisharebest\Database\Schema\Schema;
use Fisharebest\TestDatabase\AbstractTestCase;
use PDO;
use Pdo\Firebird;
use Pdo\Mysql;
use Pdo\Pgsql;
use Pdo\Sqlite;

abstract class AbstractIntegrationTestCase extends AbstractTestCase
{
    /**
     * Integration tests use a real database
     */
    protected function pdo(): PDO
    {
        $dsn      = getenv('DSN');
        $username = getenv('USERNAME');
        $password = getenv('PASSWORD');

        self::assertIsString($dsn);
        self::assertIsString($username);
        self::assertIsString($password);

        return $this->createPdo($dsn, $username, $password);
    }

    protected function schema(): Schema
    {
        return DB::schema(tables: [
            DB::table(
                name: 'departments',
                columns: [
                    DB::integer(name: 'id')->autoIncrement()->notNull(),
                    DB::varchar(name: 'name', length: 100)->notNull(),
                ],
                primary_key: DB::primaryKey(columns: ['id']),
                indexes: [
                    DB::unique(name: 'department_ux1', columns: ['name']),
                ],
            ),
            DB::table(
                name: 'employees',
                columns: [
                    DB::integer(name: 'id')->autoIncrement()->notNull(),
                    DB::varchar(name: 'name', length: 100)->notNull(),
                    DB::varchar(name: 'job_title', length: 100),
                    DB::integer(name: 'department_id')->notNull(),
                    DB::integer(name: 'manager_id'),
                    DB::float(name: 'salary')->notNull(),
                    DB::float(name: 'bonus'),
                    DB::datetime(name: 'start_date')->notNull(),
                    DB::datetime(name: 'end_date'),
                    DB::text(name: 'curriculum_vitae')->notNull(),
                    DB::text(name: 'performance_review')->null(),
                ],
                primary_key: DB::primaryKey(columns: ['id']),
                indexes: [
                    DB::index(name: 'employee_ix1', columns: ['department_id']),
                    DB::index(name: 'employee_ix2', columns: ['manager_id']),
                    DB::index(name: 'employee_ix3', columns: ['start_date', 'end_date']),
                ],
                foreign_keys: [
                    DB::foreignKey(
                        name: 'employee_fk1',
                        columns: ['department_id'],
                        foreign_table: 'departments',
                        foreign_columns: ['id'],
                    ),
                    DB::foreignKey(
                        name: 'employee_fk2',
                        columns: ['manager_id'],
                        foreign_table: 'employees',
                        foreign_columns: ['id'],
                    ),
                ],
            ),
            DB::table(
                name: 'users',
                columns: [
                    DB::integer(name: 'id')->autoIncrement()->notNull(),
                    DB::varchar(name: 'name', length: 100)->notNull(),
                    DB::varchar(name: 'email', length: 255),
                    DB::integer(name: 'age'),
                ],
                primary_key: DB::primaryKey(columns: ['id']),
            ),
            DB::table(
                name: 'categories',
                columns: [
                    DB::integer(name: 'id')->autoIncrement()->notNull(),
                    DB::integer(name: 'parent_id'),
                    DB::varchar(name: 'name', length: 100)->notNull(),
                ],
                primary_key: DB::primaryKey(columns: ['id']),
                indexes: [
                    DB::unique(name: 'category_ux1', columns: ['name']),
                    DB::index(name: 'category_ix1', columns: ['parent_id']),
                ],
                foreign_keys: [
                    DB::foreignKey(
                        name: 'category_fk1',
                        columns: ['parent_id'],
                        foreign_table: 'categories',
                        foreign_columns: ['id'],
                    ),
                ],
            ),
            DB::table(
                name: 'orders',
                columns: [
                    DB::integer(name: 'id')->autoIncrement()->notNull(),
                    DB::integer(name: 'user_id')->notNull(),
                    DB::integer(name: 'category_id'),
                    DB::float(name: 'total')->notNull(),
                    DB::varchar(name: 'status', length: 255),
                ],
                primary_key: DB::primaryKey(columns: ['id']),
                indexes: [
                    DB::index(name: 'order_ix1', columns: ['user_id']),
                    DB::index(name: 'order_ix2', columns: ['category_id']),
                ],
                foreign_keys: [
                    DB::foreignKey(
                        name: 'order_fk1',
                        columns: ['user_id'],
                        foreign_table: 'users',
                        foreign_columns: ['id'],
                    )->onDeleteCascade(),
                    DB::foreignKey(
                        name: 'order_fk2',
                        columns: ['category_id'],
                        foreign_table: 'categories',
                        foreign_columns: ['id'],
                    )->onDeleteSetNull(),
                ],
            ),
            DB::table(
                name: 'settings',
                columns: [
                    DB::varchar(name: 'key', length: 100)->notNull(),
                    DB::varchar(name: 'value', length: 255),
                ],
                primary_key: DB::primaryKey(columns: ['key']),
            ),
            DB::table(
                name: 'tags',
                columns: [
                    DB::integer(name: 'id')->autoIncrement()->notNull(),
                    DB::varchar(name: 'name', length: 100)->notNull(),
                ],
                primary_key: DB::primaryKey(columns: ['id']),
                indexes: [
                    DB::unique(name: 'tag_ux1', columns: ['name']),
                ],
            ),
            DB::table(
                name: 'order_tags',
                columns: [
                    DB::integer(name: 'order_id')->notNull(),
                    DB::integer(name: 'tag_id')->notNull(),
                ],
                primary_key: DB::primaryKey(columns: ['order_id', 'tag_id']),
                indexes: [
                    DB::index(name: 'order_tag_ix1', columns: ['order_id']),
                    DB::index(name: 'order_tag_ix2', columns: ['tag_id']),
                ],
                foreign_keys: [
                    DB::foreignKey(
                        name: 'order_tag_fk1',
                        columns: ['order_id'],
                        foreign_table: 'orders',
                        foreign_columns: ['id'],
                    )->onDeleteCascade(),
                    DB::foreignKey(
                        name: 'order_tag_fk2',
                        columns: ['tag_id'],
                        foreign_table: 'tags',
                        foreign_columns: ['id'],
                    )->onDeleteCascade(),
                ],
            ),
        ]);
    }

    protected function populateDatabase(): void
    {
        DB::query(table: 'departments')->insertBatch([
            ['name' => 'Engineering'], // id=1
            ['name' => 'Sales'],
            ['name' => 'Marketing'],
            ['name' => 'Finance'],
            ['name' => 'Operations'],
            ['name' => 'IT'],
            ['name' => 'Customer Support'],
            ['name' => 'Legal'],
            ['name' => 'Research and Development'],
        ]);

        DB::query(table: 'employees')->insertBatch([
            [
                'name'               => 'Alice',
                'job_title'          => 'CEO',
                'department_id'      => 5,
                'manager_id'         => null,
                'salary'             => 250000,
                'bonus'              => 50000,
                'start_date'         => '2010-01-15 09:00:00',
                'end_date'           => null,
                'curriculum_vitae'   => 'Experienced executive with 20 years in operations management.',
                'performance_review' => 'Exceptional leadership and vision.',
            ],
            [
                'name'               => 'Bob',
                'job_title'          => 'VP of Engineering',
                'department_id'      => 1,
                'manager_id'         => 1,
                'salary'             => 180000,
                'bonus'              => 30000,
                'start_date'         => '2012-03-01 09:00:00',
                'end_date'           => null,
                'curriculum_vitae'   => 'Senior engineering leader with distributed systems expertise.',
                'performance_review' => 'Consistently delivers complex projects on time.',
            ],
            [
                'name'               => 'Charlie',
                'job_title'          => 'VP of Sales',
                'department_id'      => 2,
                'manager_id'         => 1,
                'salary'             => 180000,
                'bonus'              => 40000,
                'start_date'         => '2013-07-20 09:00:00',
                'end_date'           => null,
                'curriculum_vitae'   => 'Proven track record in enterprise sales.',
                'performance_review' => null,
            ],
            [
                'name'               => 'Diana',
                'job_title'          => 'VP of Marketing',
                'department_id'      => 3,
                'manager_id'         => 1,
                'salary'             => 170000,
                'bonus'              => null,
                'start_date'         => '2014-02-10 09:00:00',
                'end_date'           => null,
                'curriculum_vitae'   => 'Brand strategist with global campaign experience.',
                'performance_review' => 'Strong brand growth this year.',
            ],
            [
                'name'               => 'Edward',
                'job_title'          => 'VP of Finance',
                'department_id'      => 4,
                'manager_id'         => 1,
                'salary'             => 175000,
                'bonus'              => 25000,
                'start_date'         => '2011-11-05 09:00:00',
                'end_date'           => null,
                'curriculum_vitae'   => 'CPA with extensive corporate finance background.',
                'performance_review' => null,
            ],
            [
                'name'               => 'Fiona',
                'job_title'          => 'Software Engineer',
                'department_id'      => 1,
                'manager_id'         => 2,
                'salary'             => 120000,
                'bonus'              => 10000,
                'start_date'         => '2018-04-15 09:00:00',
                'end_date'           => null,
                'curriculum_vitae'   => 'Full-stack developer specialising in PHP and TypeScript.',
                'performance_review' => 'Excellent code quality and mentorship.',
            ],
            [
                'name'               => 'George',
                'job_title'          => 'Software Engineer',
                'department_id'      => 1,
                'manager_id'         => 2,
                'salary'             => 120000,
                'bonus'              => null,
                'start_date'         => '2019-01-10 09:00:00',
                'end_date'           => null,
                'curriculum_vitae'   => 'Backend engineer focused on API design and databases.',
                'performance_review' => null,
            ],
            [
                'name'               => 'Hannah',
                'job_title'          => 'Senior Software Engineer',
                'department_id'      => 1,
                'manager_id'         => 2,
                'salary'             => 140000,
                'bonus'              => 15000,
                'start_date'         => '2016-08-22 09:00:00',
                'end_date'           => null,
                'curriculum_vitae'   => 'Tech lead with architecture and DevOps skills.',
                'performance_review' => 'Led successful platform migration.',
            ],
            [
                'name'               => 'Ivan',
                'job_title'          => 'Sales Representative',
                'department_id'      => 2,
                'manager_id'         => 3,
                'salary'             => 75000,
                'bonus'              => 20000,
                'start_date'         => '2020-02-01 09:00:00',
                'end_date'           => null,
                'curriculum_vitae'   => 'Energetic sales professional with SaaS experience.',
                'performance_review' => 'Exceeded quota by 30%.',
            ],
            [
                'name'               => 'Julia',
                'job_title'          => 'Sales Representative',
                'department_id'      => 2,
                'manager_id'         => 3,
                'salary'             => 75000,
                'bonus'              => 15000,
                'start_date'         => '2020-06-15 09:00:00',
                'end_date'           => null,
                'curriculum_vitae'   => 'Relationship-driven seller with a strong pipeline.',
                'performance_review' => null,
            ],
            [
                'name'               => 'Kevin',
                'job_title'          => 'Marketing Specialist',
                'department_id'      => 3,
                'manager_id'         => 4,
                'salary'             => 85000,
                'bonus'              => null,
                'start_date'         => '2021-01-10 09:00:00',
                'end_date'           => null,
                'curriculum_vitae'   => 'Digital marketing expert with SEO and analytics focus.',
                'performance_review' => 'Grew organic traffic by 45%.',
            ],
            [
                'name'               => 'Laura',
                'job_title'          => 'Content Writer',
                'department_id'      => 3,
                'manager_id'         => 4,
                'salary'             => 70000,
                'bonus'              => 5000,
                'start_date'         => '2021-09-01 09:00:00',
                'end_date'           => null,
                'curriculum_vitae'   => 'Creative writer with technical documentation experience.',
                'performance_review' => null,
            ],
            [
                'name'               => 'Michael',
                'job_title'          => 'Financial Analyst',
                'department_id'      => 4,
                'manager_id'         => 5,
                'salary'             => 95000,
                'bonus'              => 8000,
                'start_date'         => '2019-05-20 09:00:00',
                'end_date'           => null,
                'curriculum_vitae'   => 'Quantitative analyst with forecasting expertise.',
                'performance_review' => 'Accurate quarterly forecasts.',
            ],
            [
                'name'               => 'Natalie',
                'job_title'          => 'Accountant',
                'department_id'      => 4,
                'manager_id'         => 5,
                'salary'             => 80000,
                'bonus'              => null,
                'start_date'         => '2020-08-12 09:00:00',
                'end_date'           => null,
                'curriculum_vitae'   => 'Detail-oriented accountant with audit experience.',
                'performance_review' => null,
            ],
            [
                'name'               => 'Oscar',
                'job_title'          => 'Operations Manager',
                'department_id'      => 5,
                'manager_id'         => 1,
                'salary'             => 110000,
                'bonus'              => 12000,
                'start_date'         => '2017-03-15 09:00:00',
                'end_date'           => null,
                'curriculum_vitae'   => 'Logistics and supply chain management specialist.',
                'performance_review' => 'Reduced operational costs by 15%.',
            ],
            [
                'name'               => 'Patricia',
                'job_title'          => 'IT Manager',
                'department_id'      => 6,
                'manager_id'         => 1,
                'salary'             => 130000,
                'bonus'              => 10000,
                'start_date'         => '2015-06-01 09:00:00',
                'end_date'           => null,
                'curriculum_vitae'   => 'Infrastructure and security specialist.',
                'performance_review' => null,
            ],
            [
                'name'               => 'Quentin',
                'job_title'          => 'System Administrator',
                'department_id'      => 6,
                'manager_id'         => 16,
                'salary'             => 95000,
                'bonus'              => null,
                'start_date'         => '2019-09-10 09:00:00',
                'end_date'           => null,
                'curriculum_vitae'   => 'Linux and cloud infrastructure administrator.',
                'performance_review' => 'Maintained 99.9% uptime.',
            ],
            [
                'name'               => 'Rachel',
                'job_title'          => 'Customer Support Lead',
                'department_id'      => 7,
                'manager_id'         => 1,
                'salary'             => 90000,
                'bonus'              => 7000,
                'start_date'         => '2018-01-20 09:00:00',
                'end_date'           => null,
                'curriculum_vitae'   => 'Customer success leader with team management experience.',
                'performance_review' => 'Improved satisfaction scores to 95%.',
            ],
            [
                'name'               => 'Steve',
                'job_title'          => 'Support Agent',
                'department_id'      => 7,
                'manager_id'         => 18,
                'salary'             => 55000,
                'bonus'              => null,
                'start_date'         => '2022-03-01 09:00:00',
                'end_date'           => null,
                'curriculum_vitae'   => 'Frontline support with troubleshooting skills.',
                'performance_review' => null,
            ],
            [
                'name'               => 'Tanya',
                'job_title'          => 'Research Scientist',
                'department_id'      => 9,
                'manager_id'         => 2,
                'salary'             => 135000,
                'bonus'              => 10000,
                'start_date'         => '2017-11-01 09:00:00',
                'end_date'           => null,
                'curriculum_vitae'   => 'PhD in machine learning with published research.',
                'performance_review' => 'Patent filed for novel algorithm.',
            ],
            [
                'name'               => 'Ulrich',
                'job_title'          => 'QA Engineer',
                'department_id'      => 5,
                'manager_id'         => 2,
                'salary'             => 95000,
                'bonus'              => 5000,
                'start_date'         => '2020-04-15 09:00:00',
                'end_date'           => null,
                'curriculum_vitae'   => 'Test automation specialist with CI/CD expertise.',
                'performance_review' => null,
            ],
            [
                'name'               => 'Vanessa',
                'job_title'          => 'HR Director',
                'department_id'      => 5,
                'manager_id'         => 1,
                'salary'             => 140000,
                'bonus'              => 15000,
                'start_date'         => '2014-09-01 09:00:00',
                'end_date'           => null,
                'curriculum_vitae'   => 'People operations leader with culture-building focus.',
                'performance_review' => 'Reduced turnover by 20%.',
            ],
            [
                'name'               => 'William',
                'job_title'          => 'HR Coordinator',
                'department_id'      => 6,
                'manager_id'         => 22,
                'salary'             => 65000,
                'bonus'              => null,
                'start_date'         => '2022-01-10 09:00:00',
                'end_date'           => null,
                'curriculum_vitae'   => 'Recruitment and onboarding coordinator.',
                'performance_review' => null,
            ],
            [
                'name'               => 'Xena',
                'job_title'          => 'Software Engineer',
                'department_id'      => 1,
                'manager_id'         => 8,
                'salary'             => 120000,
                'bonus'              => 10000,
                'start_date'         => '2021-06-01 09:00:00',
                'end_date'           => '2024-12-31 17:00:00',
                'curriculum_vitae'   => 'Frontend specialist in React and accessibility.',
                'performance_review' => 'Great attention to UI detail.',
            ],
            [
                'name'               => 'Yusuf',
                'job_title'          => null,
                'department_id'      => 9,
                'manager_id'         => 2,
                'salary'             => 110000,
                'bonus'              => null,
                'start_date'         => '2023-01-15 09:00:00',
                'end_date'           => '2025-06-30 17:00:00',
                'curriculum_vitae'   => 'Data scientist with Python and R expertise.',
                'performance_review' => null,
            ],
            [
                'name'               => 'Zara',
                'job_title'          => null,
                'department_id'      => 5,
                'manager_id'         => 15,
                'salary'             => 70000,
                'bonus'              => 3000,
                'start_date'         => '2023-06-01 09:00:00',
                'end_date'           => '2024-06-01 17:00:00',
                'curriculum_vitae'   => 'Operations analyst with process improvement focus.',
                'performance_review' => 'Showed initiative in streamlining workflows.',
            ],
        ]);

        DB::query(table: 'categories')->insertBatch([
            ['parent_id' => null, 'name' => 'Electronics'],   // id=1
            ['parent_id' => null, 'name' => 'Clothing'],      // id=2
            ['parent_id' => 1,    'name' => 'Computers'],     // id=3
            ['parent_id' => 1,    'name' => 'Phones'],        // id=4
            ['parent_id' => 3,    'name' => 'Laptops'],       // id=5
            ['parent_id' => 3,    'name' => 'Desktops'],      // id=6
            ['parent_id' => 2,    'name' => 'Shirts'],        // id=7
            ['parent_id' => 2,    'name' => 'Trousers'],      // id=8
        ]);

        DB::query(table: 'tags')->insertBatch([
            ['name' => 'urgent'],     // id=1
            ['name' => 'wholesale'],  // id=2
            ['name' => 'domestic'],   // id=3
            ['name' => 'export'],     // id=4
            ['name' => 'fragile'],    // id=5
        ]);
    }
}
