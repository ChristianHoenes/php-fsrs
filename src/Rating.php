<?php

declare(strict_types=1);

namespace PhpFsrs;

/**
 * The four possible ratings a card can be given during a review.
 *
 * Source: https://github.com/open-spaced-repetition/py-fsrs/blob/main/fsrs/rating.py
 */
enum Rating: int
{
    case Again = 1;
    case Hard = 2;
    case Good = 3;
    case Easy = 4;
}
