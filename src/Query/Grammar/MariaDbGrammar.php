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

use function sprintf;

/**
 * MariaDB grammar — supports RETURNING.
 */
final readonly class MariaDbGrammar extends AbstractMySqlGrammar
{
    #[NoDiscard]
    #[Override]
    public function driver(): Driver
    {
        return Driver::MariaDB;
    }

    #[NoDiscard]
    #[Override]
    public function compileRegex(string $column, string $value, CaseSensitivity $case_sensitivity): string
    {
        return match ($case_sensitivity) {
            CaseSensitivity::Sensitive   => sprintf('%s REGEXP %s', $column, $value),
            CaseSensitivity::Insensitive => sprintf("%s REGEXP CONCAT('(?i)', %s)", $column, $value),
        };
    }
}
