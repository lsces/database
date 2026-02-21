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

final readonly class ArithmeticExpression implements Expression
{
    public function __construct(
        public Expression $left,
        public ArithmeticOperator $operator,
        public Expression $right,
    ) {
    }

    /**
     * @param list<string> $aliases
     */
    #[NoDiscard]
    #[Override]
    public function compile(GrammarInterface $grammar, array $aliases = []): string
    {
        $left  = $this->compileOperand($this->left, $grammar, $aliases);
        $right = $this->compileOperand($this->right, $grammar, $aliases);

        if ($this->operator === ArithmeticOperator::Modulus) {
            return $grammar->compileModulus($left, $right);
        }

        return $grammar->compileArithmetic($left, $this->operator, $right);
    }

    /**
     * @param list<string> $aliases
     */
    private function compileOperand(Expression $operand, GrammarInterface $grammar, array $aliases): string
    {
        $sql = $operand->compile($grammar, $aliases);

        if ($operand instanceof Value) {
            $value = $operand->value;
        } elseif ($operand instanceof RawExpression && $operand->sql === '?' && count($operand->bindings) === 1) {
            $value = $operand->bindings[0];
        } else {
            return $sql;
        }

        if (!is_int($value) && !is_float($value)) {
            return $sql;
        }

        return $grammar->compileArithmeticOperand($sql, $value);
    }

    #[NoDiscard]
    #[Override]
    public function getBindings(): array
    {
        return array_merge($this->left->getBindings(), $this->right->getBindings());
    }
}
