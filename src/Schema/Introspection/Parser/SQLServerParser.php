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
use function str_starts_with;
use function substr;

final readonly class SQLServerParser extends Parser
{
    #[NoDiscard]
    #[Override]
    public function parseDefault(string $default): float|int|string|null
    {
        // SQL-Server often wraps defaults in one or more pairs of parentheses.  e.g. 123 becomes ((123))
        while (str_starts_with($default, '(') && str_ends_with($default, ')')) {
            $default = substr($default, 1, -1);
        }

        return parent::parseDefault(default: $default);
    }
}
