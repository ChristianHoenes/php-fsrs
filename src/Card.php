<?php

declare(strict_types=1);

namespace PhpFsrs;

use DateTimeImmutable;
use DateTimeZone;

/**
 * An immutable memory-state value object.
 *
 * A Card holds no card content and no identity — that is the consuming
 * application's responsibility. Reviewing a card never mutates it; it
 * always returns a new instance. Discarding the result of a review (the
 * "cram mode" use case) therefore requires no special handling.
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
