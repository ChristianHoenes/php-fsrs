<?php

declare(strict_types=1);

namespace PhpFsrs;

use DateTimeImmutable;

/**
 * Immutable record of a single review event.
 *
 * Source: https://github.com/open-spaced-repetition/py-fsrs/blob/main/fsrs/review_log.py
 */
final class ReviewLog
{
    public function __construct(
        public readonly Rating $rating,
        public readonly DateTimeImmutable $reviewedAt,
        public readonly ?int $reviewDurationMs = null,
    ) {
    }
}
