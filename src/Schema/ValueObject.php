<?php

/**
 * @copyright (c) 2026 Greg Roach <greg@subaqua.co.uk>
 * @license GPL-3.0-or-later
 */

declare(strict_types=1);

namespace Fisharebest\Database\Schema;

use NoDiscard;
use Override;

abstract readonly class ValueObject implements ValueObjectInterface
{
    #[NoDiscard]
    #[Override]
    final public function equals(ValueObjectInterface $other): bool
    {
        return $this->isEqualTo(other: $other);
    }

    #[NoDiscard]
    #[Override]
    final public function notEquals(ValueObjectInterface $other): bool
    {
        return !$this->equals(other: $other);
    }

    /**
     * Compare two value objects of the same concrete type.
     *
     * Implementations deliberately throw a LogicException when $other is a different concrete
     * type, rather than returning false.  This is a fail-fast contract, not an oversight:
     *
     *  - The migration engine only ever compares value objects that are already known to be the
     *    same kind — either guarded by an explicit `::class === ::class` check (see
     *    AbstractAdaptor::alterExistingColumns) or keyed by name within a single collection (e.g.
     *    foreign keys / indexes).  A comparison between two different concrete types therefore
     *    signals a programming error (such as comparing an index to a column), which we want to
     *    surface loudly instead of masking as a bland "not equal".
     *  - Aggregate equality (Table / Schema) short-circuits on the name before comparing children,
     *    so a cross-type comparison only arises for a same-named column whose modelled type has
     *    changed.  Migrations are computed by the structured diff above, never by whole-schema
     *    equals(), so that situation is genuine misuse of the equality helper.
     *
     * The single deliberate exception is UnsupportedType (see that class), which is produced by
     * introspection and must compare unequal — without throwing — against every known type.
     */
    #[NoDiscard]
    abstract protected function isEqualTo(ValueObjectInterface $other): bool;

    /**
     * @param list<ValueObjectInterface> $array1
     * @param list<ValueObjectInterface> $array2
     */
    #[NoDiscard]
    protected static function arrayEquals(array $array1, array $array2): bool
    {
        foreach ($array1 as $value1) {
            $found = false;

            foreach ($array2 as $key => $value2) {
                if ($value1->equals(other: $value2)) {
                    unset($array2[$key]);
                    $found = true;
                    break;
                }
            }

            if (!$found) {
                return false;
            }
        }

        return $array2 === [];
    }
}
