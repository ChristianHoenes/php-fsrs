<?php

declare(strict_types=1);

namespace PhpFsrs\Tests\Unit;

use InvalidArgumentException;
use PhpFsrs\Parameters;
use PHPUnit\Framework\TestCase;

final class ParametersTest extends TestCase
{
    public function testDefaultParametersAreValid(): void
    {
        $parameters = Parameters::default();

        self::assertCount(21, $parameters->values);
        self::assertSame(0.212, $parameters->get(0));
        self::assertSame(0.1542, $parameters->get(20));
    }

    public function testRejectsWrongParameterCount(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Expected 21 parameters, got 19.');

        new Parameters(array_fill(0, 19, 1.0));
    }

    public function testRejectsOutOfBoundsParameter(): void
    {
        $values = Parameters::default()->values;
        $values[4] = 999.0; // upper bound for w[4] is 10.0

        $this->expectException(InvalidArgumentException::class);

        new Parameters($values);
    }

    public function testDecayAndFactorAreDerivedFromLastWeight(): void
    {
        $values = Parameters::default()->values;
        $values[20] = 0.2;

        $parameters = new Parameters($values);

        self::assertSame(-0.2, $parameters->decay);
        self::assertEqualsWithDelta((0.9 ** (1 / -0.2)) - 1, $parameters->factor, 1e-12);
    }
}
