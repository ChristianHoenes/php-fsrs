<?php

declare(strict_types=1);

namespace PhpFsrs;

use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;

/**
 * An immutable memory-state value object.
 *
 * A Card holds no card content and no identity — that is the consuming
 * application's responsibility. Reviewing a card never mutates it; it
 * always returns a new instance. Discarding the result of a review (the
 * "cram mode" use case) therefore requires no special handling.
 *
 * A Card is also the boundary at which an application typically
 * reconstructs state from storage. Its numeric fields are validated on
 * construction so that corrupted or hand-built state (e.g. a stability of
 * 0) fails loudly here, instead of silently propagating a division by
 * zero or NAN through the scheduler's formulas later on.
 *
 * Source: https://github.com/open-spaced-repetition/py-fsrs/blob/main/fsrs/card.py
 */
final class Card
{
    public function __construct(
        public readonly State $state,
        public readonly ?int $step,
        public readonly ?float $stability,
        public readonly ?float $difficulty,
        public readonly DateTimeImmutable $due,
        public readonly ?DateTimeImmutable $lastReview,
    ) {
        if ($step !== null && $step < 0) {
            throw new InvalidArgumentException("step must be null or >= 0, got {$step}.");
        }

        if ($stability !== null && (!is_finite($stability) || $stability < Parameters::STABILITY_MIN)) {
            throw new InvalidArgumentException(
                "stability must be null or a finite number >= " . Parameters::STABILITY_MIN . ", got {$stability}."
            );
        }

        $difficultyOutOfRange = $difficulty !== null && (
            !is_finite($difficulty)
            || $difficulty < Parameters::MIN_DIFFICULTY
            || $difficulty > Parameters::MAX_DIFFICULTY
        );

        if ($difficultyOutOfRange) {
            throw new InvalidArgumentException(
                'difficulty must be null or a finite number within ['
                . Parameters::MIN_DIFFICULTY . ', ' . Parameters::MAX_DIFFICULTY . "], got {$difficulty}."
            );
        }
    }

    /**
     * Creates a brand-new card in the Learning state, due now.
     */
    public static function new(?DateTimeImmutable $now = null): self
    {
        $now ??= new DateTimeImmutable('now', new DateTimeZone('UTC'));

        return new self(
            state: State::Learning,
            step: 0,
            stability: null,
            difficulty: null,
            due: $now,
            lastReview: null,
        );
    }
}
