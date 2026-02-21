<?php

/**
 * @copyright (c) 2026 Greg Roach <greg@subaqua.co.uk>
 * @license GPL-3.0-or-later
 */

declare(strict_types=1);

namespace Fisharebest\Database\Query;

use Fisharebest\Database\Query\Grammar\GrammarInterface;
use NoDiscard;
use Override;

use function array_map;
use function array_merge;
use function array_shift;
use function array_values;
use function explode;

/**
 * A SQL function call expression, e.g. MIN(salary), COALESCE(a, b, c).
 * The template uses %s placeholders for each argument. Any other character,
 * including a literal %, is emitted verbatim, so date masks (e.g. '%Y-%m-%d')
 * and LIKE patterns are safe.
 * Arguments that are strings are treated as column names and wrapped by the grammar.
 * Arguments that are Expression objects are compiled recursively.
 *
 * For DB helper methods, the convention is:
 * - Parameters named $column: strings are interpreted as column names.
 * - Other parameters: strings/ints are interpreted as literal values (wrapped as bound parameters).
 * - Callers can always pass an Expression to override these defaults.
 */
final readonly class FunctionExpression implements Expression
{
    /**
     * @param string                               $template  A template with %s placeholders, e.g. 'MIN(%s)'
     * @param array<int|string, Expression|string> $arguments Column names (strings) or nested expressions
     */
    public function __construct(
        public string $template,
        public array $arguments,
    ) {
    }

    /**
     * @param list<string> $aliases
     */
    #[NoDiscard]
    #[Override]
    public function compile(GrammarInterface $grammar, array $aliases = []): string
    {
        $args = array_values(array_map(
            static fn (Expression|string $arg): string => $arg instanceof Expression
                ? $arg->compile($grammar, $aliases)
                : $grammar->wrapColumn($arg, $aliases),
            $this->arguments,
        ));

        $parts  = explode('%s', $this->template);
        $result = array_shift($parts) ?? '';

        foreach ($parts as $index => $part) {
            $result .= ($args[$index] ?? '%s') . $part;
        }

        return $result;
    }

    #[NoDiscard]
    #[Override]
    public function getBindings(): array
    {
        $bindings = [];

        foreach ($this->arguments as $arg) {
            if ($arg instanceof Expression) {
                $bindings = array_merge($bindings, $arg->getBindings());
            }
        }

        return $bindings;
    }
}
