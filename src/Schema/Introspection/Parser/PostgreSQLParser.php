<?php

/**
 * @copyright (c) 2026 Greg Roach <greg@subaqua.co.uk>
 * @license GPL-3.0-or-later
 */

declare(strict_types=1);

namespace Fisharebest\Database\Schema\Introspection\Parser;

use NoDiscard;
use Override;

use function str_ends_with;
use function strlen;
use function substr;

final readonly class PostgreSQLParser extends Parser
{
    #[NoDiscard]
    #[Override]
    public function parseDefault(string $default): float|int|string|null
    {
        if (str_ends_with($default, '::character varying')) {
            $default = substr($default, 0, -strlen('::character varying'));
        }

        return parent::parseDefault(default: $default);
    }
}
