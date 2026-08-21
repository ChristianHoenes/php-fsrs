<?php

declare(strict_types=1);

namespace PhpFsrs\Tests\Unit;

use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;
use PhpFsrs\Card;
use PhpFsrs\Rating;
use PhpFsrs\Scheduler;
use PhpFsrs\State;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class SchedulerTest extends TestCase
{
    public function testRejectsNonUtcDatetime(): void
    {
        $scheduler = new Scheduler();
        $card = Card::new();
        $berlin = new DateTimeImmutable('2024-01-01T00:00:00', new DateTimeZone('Europe/Berlin'));

        $this->expectException(InvalidArgumentException::class);

        $scheduler->review($card, Rating::Good, $berlin);
    }

    /**
     * A DateTimeImmutable built from a Unix timestamp, or via
     * DateTime::createFromFormat('U', ...), carries a fixed "+00:00" offset
     * timezone rather than the named "UTC" zone, even though it represents
     * the same instant. The library must accept it rather than reject it
     * on a string-name mismatch.
     */
    public function testAcceptsFixedZeroOffsetTimezoneAsUtc(): void
    {
        $scheduler = new Scheduler();
        $card = Card::new();
        $fixedOffset = new DateTimeImmutable('@' . time());

        $result = $scheduler->review($card, Rating::Good, $fixedOffset);

        self::assertSame(State::Learning, $result->card->state);
    }

    public function testRetrievabilityOfAnUnreviewedCardIsZero(): void
    {
        $scheduler = new Scheduler();
        $card = Card::new();
        $now = new DateTimeImmutable('now', new DateTimeZone('UTC'));

        self::assertSame(0.0, $scheduler->retrievabilityAt($card, $now));
    }

    public function testRetrievabilityRightAfterReviewIsAboutNinetyPercent(): void
    {
        $scheduler = new Scheduler(desiredRetention: 0.9);
        $now = new DateTimeImmutable('2024-01-01T00:00:00', new DateTimeZone('UTC'));

        $card = Card::new($now);
        $card = $scheduler->review($card, Rating::Good, $now)->card;

        // Force the card into the Review state with a further review, then
        // check retrievability exactly one stability-interval later.
        $card = $scheduler->review($card, Rating::Good, $card->due)->card;

        self::assertSame(State::Review, $card->state);

        $lastReview = $card->lastReview ?? throw new RuntimeException('Expected a reviewed card.');
        $stability = $card->stability ?? throw new RuntimeException('Expected a card with stability.');

        $atOneStability = $lastReview->modify(sprintf('+%d days', (int) round($stability)));
        $retrievability = $scheduler->retrievabilityAt($card, $atOneStability);

        self::assertEqualsWithDelta(0.9, $retrievability, 0.02);
    }

    public function testPreviewReturnsAllFourOutcomesWithoutMutatingTheCard(): void
    {
        $scheduler = new Scheduler();
        $now = new DateTimeImmutable('2024-01-01T00:00:00', new DateTimeZone('UTC'));
        $card = Card::new($now);
        $card = $scheduler->review($card, Rating::Good, $now)->card;

        $preview = $scheduler->preview($card, $card->due);

        self::assertCount(4, $preview);
        foreach (Rating::cases() as $rating) {
            self::assertArrayHasKey($rating->value, $preview);
            self::assertNotSame($card, $preview[$rating->value]->card);
        }

        // Previewing again from the same card must be deterministic and
        // must not have changed the card used to generate it.
        $secondPreview = $scheduler->preview($card, $card->due);
        self::assertEquals($preview[Rating::Good->value]->card, $secondPreview[Rating::Good->value]->card);
    }

    public function testDisablingFuzzingIsDeterministic(): void
    {
        $now = new DateTimeImmutable('2024-01-01T00:00:00', new DateTimeZone('UTC'));

        $schedulerA = new Scheduler(enableFuzzing: false);
        $schedulerB = new Scheduler(enableFuzzing: false);

        $cardA = Card::new($now);
        $cardB = Card::new($now);

        foreach ([Rating::Good, Rating::Good, Rating::Good, Rating::Good] as $rating) {
            $resultA = $schedulerA->review($cardA, $rating, $now);
            $resultB = $schedulerB->review($cardB, $rating, $now);

            self::assertSame($resultA->card->due->getTimestamp(), $resultB->card->due->getTimestamp());

            $cardA = $resultA->card;
            $cardB = $resultB->card;
            $now = $cardA->due;
        }
    }
}
