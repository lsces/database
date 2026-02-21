<?php

/**
 * @copyright (c) 2026 Greg Roach <greg@subaqua.co.uk>
 * @license GPL-3.0-or-later
 */

declare(strict_types=1);

namespace Fisharebest\Database\Schema\Introspection\Metadata;

use Fisharebest\Database\Schema\MigrationMode;
use Fisharebest\Database\Schema\Schema;
use Fisharebest\Database\Sql;

/**
 * Simple data-transfer object to allow schemas and the SQL used to create them
 * to be passed around as a single object.
 */
final readonly class MigrationState
{
    /**
     * @param array<string, bool> $primary_key_deferrals
     */
    public function __construct(
        public Schema $source,
        public Schema $target,
        public MigrationMode $mode,
        public Sql $sql,
        public array $primary_key_deferrals = [],
    ) {
    }
}
