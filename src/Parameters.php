<?php

declare(strict_types=1);

namespace PhpFsrs;

use InvalidArgumentException;

/**
 * The 21 trainable weights of FSRS-6, plus the derived forgetting-curve
 * decay and factor.
 *
 * This library does not train these weights — see the "Optimizer" section
 * of the README. It only validates and applies weights that were trained
 * elsewhere (e.g. with py-fsrs or the Rust/Python FSRS optimizer).
 *
 * Default values and bounds source (retrieved for FSRS-6):
 * https://github.com/open-spaced-repetition/py-fsrs/blob/main/fsrs/scheduler.py
 * (DEFAULT_PARAMETERS, LOWER_BOUNDS_PARAMETERS, UPPER_BOUNDS_PARAMETERS)
 * Cross-checked against:
 * https://github.com/open-spaced-repetition/awesome-fsrs/wiki/The-Algorithm
 */
final class Parameters
{
    public const COUNT = 21;

    private const DEFAULTS = [
        0.212, 1.2931, 2.3065, 8.2956, 6.4133, 0.8334, 3.0194, 0.001,
        1.8722, 0.1666, 0.796, 1.4835, 0.0614, 0.2629, 1.6483, 0.6014,
        1.8729, 0.5425, 0.0912, 0.0658, 0.1542,
    ];

    /**
     * Floor and range applied to stability and difficulty everywhere they're
     * used — in this class, in Scheduler's clamping, and in Card's
     * constructor validation. A single source of truth so those three
     * places can never drift apart.
     */
    public const STABILITY_MIN = 0.001;
    public const MIN_DIFFICULTY = 1.0;
    public const MAX_DIFFICULTY = 10.0;

    private const INITIAL_STABILITY_MAX = 100.0;

    private const LOWER_BOUNDS = [
        self::STABILITY_MIN, self::STABILITY_MIN, self::STABILITY_MIN, self::STABILITY_MIN,
        1.0, 0.001, 0.001, 0.001, 0.0, 0.0, 0.001, 0.001, 0.001, 0.001, 0.0, 0.0,
        1.0, 0.0, 0.0, 0.0, 0.1,
    ];

    private const UPPER_BOUNDS = [
        self::INITIAL_STABILITY_MAX, self::INITIAL_STABILITY_MAX,
        self::INITIAL_STABILITY_MAX, self::INITIAL_STABILITY_MAX,
        10.0, 4.0, 4.0, 0.75, 4.5, 0.8, 3.5, 5.0, 0.25, 0.9, 4.0, 1.0,
        6.0, 2.0, 2.0, 0.8, 0.8,
    ];

    /** @var list<float> */
    public readonly array $values;

    /** Negative decay exponent used in the forgetting curve (-w[20]). */
    public readonly float $decay;

    /** Forgetting-curve factor derived from the decay so that R(S,S) = 0.9. */
    public readonly float $factor;

    /**
     * @param array<int, float> $values Exactly 21 FSRS-6 weights, in w[0]..w[20] order.
     */
    public function __construct(array $values)
    {
        $values = array_values($values);

        if (count($values) !== self::COUNT) {
            throw new InvalidArgumentException(
                sprintf('Expected %d parameters, got %d.', self::COUNT, count($values))
            );
        }

        $errors = [];
        foreach ($values as $index => $value) {
            if ($value < self::LOWER_BOUNDS[$index] || $value > self::UPPER_BOUNDS[$index]) {
                $errors[] = sprintf(
                    'parameters[%d] = %s is out of bounds: (%s, %s)',
                    $index,
                    $value,
                    self::LOWER_BOUNDS[$index],
                    self::UPPER_BOUNDS[$index]
                );
            }
        }

        if ($errors !== []) {
            throw new InvalidArgumentException(
                "One or more parameters are out of bounds:\n" . implode("\n", $errors)
            );
        }

        $this->values = $values;

        $decay = -$values[20];
        $this->decay = $decay;
        $this->factor = (0.9 ** (1 / $decay)) - 1;
    }

    public static function default(): self
    {
        return new self(self::DEFAULTS);
    }

    public function get(int $index): float
    {
        return $this->values[$index];
    }
}
