<?php

declare(strict_types=1);

namespace PhpFsrs\Tests\Unit;

use DateTimeImmutable;
use DateTimeZone;
use PhpFsrs\Card;
use PhpFsrs\Rating;
use PhpFsrs\Scheduler;
use PhpFsrs\State;
use PHPUnit\Framework\TestCase;

final class CardTest extends TestCase
{
    public function testNewCardStartsInLearningState(): void
    {
        $now = new DateTimeImmutable('2024-01-01T00:00:00', new DateTimeZone('UTC'));
        $card = Card::new($now);

        self::assertSame(State::Learning, $card->state);
        self::assertSame(0, $card->step);
        self::assertNull($card->stability);
        self::assertNull($card->difficulty);
        self::assertNull($card->lastReview);
        self::assertSame($now, $card->due);
    }

    public function testReviewingDoesNotMutateTheOriginalCard(): void
    {
        $now = new DateTimeImmutable('2024-01-01T00:00:00', new DateTimeZone('UTC'));
        $card = Card::new($now);
        $scheduler = new Scheduler();

        $scheduler->review($card, Rating::Good, $now);

        // Discarding the result (the "cram mode" use case) must leave the
        // original card completely untouched.
        self::assertSame(State::Learning, $card->state);
        self::assertSame(0, $card->step);
        self::assertNull($card->stability);
        self::assertNull($card->difficulty);
    }
}
