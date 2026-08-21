<?php

declare(strict_types=1);

namespace PhpFsrs;

/**
 * The learning state of a Card.
 *
 * Source: https://github.com/open-spaced-repetition/py-fsrs/blob/main/fsrs/state.py
 */
enum State: int
{
    case Learning = 1;
    case Review = 2;
    case Relearning = 3;
}
