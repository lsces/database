<?php

/**
 * @copyright (c) 2026 Greg Roach <greg@subaqua.co.uk>
 * @license GPL-3.0-or-later
 */

declare(strict_types=1);

namespace Fisharebest\Database\Query\Grammar;

use Fisharebest\Database\Driver;
use Fisharebest\Database\Query\CaseSensitivity;
use NoDiscard;
use Override;

/**
 * MySQL grammar — does not support RETURNING.
 */
final readonly class MySqlGrammar extends AbstractMySqlGrammar
{
    #[NoDiscard]
    #[Override]
    public function driver(): Driver
    {
        return Driver::MySQL;
    }

    #[NoDiscard]
    #[Override]
    public function compileRegex(string $column, string $value, CaseSensitivity $case_sensitivity): string
    {
        return match ($case_sensitivity) {
            CaseSensitivity::Sensitive   => sprintf("REGEXP_LIKE(%s, %s, 'c')", $column, $value),
            CaseSensitivity::Insensitive => sprintf("REGEXP_LIKE(%s, %s, 'i')", $column, $value),
        };
    }

    #[NoDiscard]
    #[Override]
    public function supportsReturning(): bool
    {
        return false;
    }
}
