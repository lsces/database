<?php

/**
 * @copyright (c) 2026 Greg Roach <greg@subaqua.co.uk>
 * @license GPL-3.0-or-later
 */

declare(strict_types=1);

namespace Fisharebest\Database\Schema;

/**
 * Controls how a migration handles data that conflicts with the target schema.
 *
 * Migrations often proceed in stages:
 *  1. Keep orphans — add new structure, preserve old columns/tables for data migration
 *  2. Drop orphans — after data has been migrated, remove the old objects
 *
 * The $strict_not_null flag controls how NOT NULL constraints are applied.  It has
 * no default, so the caller must consciously choose the behaviour for each migration:
 *
 *  - false (lax): the migration is data-aware.  A new NOT NULL column with no default
 *    is added as nullable when the table already contains rows, and a nullable column
 *    is only tightened to NOT NULL when it contains no NULL values.  Otherwise the
 *    tightening is deferred.  A primary key is also deferred while any of its columns
 *    contain NULL values.  This allows the application to populate the data and run the
 *    migration again.
 *  - true (strict): NOT NULL constraints are always emitted.  The migration will fail
 *    loudly if existing data conflicts, signalling that the lax phase should be run and
 *    the data migrated first.  For example, adding a NOT NULL primary-key column to a
 *    populated table requires a lax migration, a data backfill and then a strict migration.
 */
final readonly class MigrationMode
{
    public function __construct(
        public bool $strict_not_null,
        public bool $drop_orphan_columns = false,
        public bool $drop_orphan_tables = false,
    ) {
    }
}
