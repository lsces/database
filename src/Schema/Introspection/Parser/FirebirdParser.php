<?php

/**
 * @copyright (c) 2026 Greg Roach <greg@subaqua.co.uk>
 * @license GPL-3.0-or-later
 */

declare(strict_types=1);

namespace Fisharebest\Database\Schema\Introspection\Parser;

use NoDiscard;
use Override;

use function str_starts_with;
use function substr;

final readonly class FirebirdParser extends Parser
{
    #[NoDiscard]
    #[Override]
    public function parseDefault(string $default): float|int|string|null
    {
        if (str_starts_with($default, 'DEFAULT ')) {
            $default = substr($default, 8);
        }

        return parent::parseDefault(default: $default);
    }
}
