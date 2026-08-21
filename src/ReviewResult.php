<?php

declare(strict_types=1);

namespace PhpFsrs;

/**
 * The outcome of reviewing a card: the new memory state and the log entry
 * for that review.
 */
final class ReviewResult
{
    public function __construct(
        public readonly Card $card,
        public readonly ReviewLog $log,
    ) {
    }
}
