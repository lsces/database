<?php

/**
 * @copyright (c) 2026 Greg Roach <greg@subaqua.co.uk>
 * @license GPL-3.0-or-later
 */

declare(strict_types=1);

namespace Fisharebest\TestDatabase\Unit\Schema;

use Fisharebest\Database\Schema\ValueObject;
use Fisharebest\Database\Schema\ValueObjectInterface;
use NoDiscard;
use PHPUnit\Framework\Attributes\CoversClass;
use Fisharebest\TestDatabase\AbstractTestCase;

#[CoversClass(ValueObject::class)]
class ValueObjectTest extends AbstractTestCase
{
    private function createValueObject(string $id): ValueObject
    {
        return new readonly class ($id) extends ValueObject {
            public function __construct(public string $id)
            {
            }

            #[NoDiscard]
            protected function isEqualTo(ValueObjectInterface $other): bool
            {
                return $other instanceof static && $this->id === $other->id;
            }
        };
    }

    public function testEqualsReturnsTrueForSameValue(): void
    {
        $a = $this->createValueObject('foo');
        $b = $this->createValueObject('foo');

        self::assertTrue($a->equals($b));
    }

    public function testEqualsReturnsFalseForDifferentValue(): void
    {
        $a = $this->createValueObject('foo');
        $b = $this->createValueObject('bar');

        self::assertFalse($a->equals($b));
    }

    public function testNotEqualsReturnsFalseForSameValue(): void
    {
        $a = $this->createValueObject('foo');
        $b = $this->createValueObject('foo');

        self::assertFalse($a->notEquals($b));
    }

    public function testNotEqualsReturnsTrueForDifferentValue(): void
    {
        $a = $this->createValueObject('foo');
        $b = $this->createValueObject('bar');

        self::assertTrue($a->notEquals($b));
    }
}
