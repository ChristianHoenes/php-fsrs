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
use RuntimeException;

/**
 * Further scenarios ported from py-fsrs's own test suite, covering branches
 * not already exercised by ReferenceVectorsTest: empty step lists, the Hard
 * same-day clamp, the maximum-interval cap, and the stability floor.
 *
 * Source: https://github.com/open-spaced-repetition/py-fsrs/blob/main/tests/test_basic.py
 */
final class AdditionalReferenceVectorsTest extends TestCase
{
    public function testMaximumIntervalIsNeverExceeded(): void
    {
        $scheduler = new Scheduler(maximumInterval: 100);
        $now = $this->utc('2024-01-01T00:00:00');

        $card = Card::new($now);

        foreach ([Rating::Easy, Rating::Good, Rating::Easy, Rating::Good] as $rating) {
            $card = $scheduler->review($card, $rating, $card->due)->card;
            $lastReview = $card->lastReview ?? throw new RuntimeException('Expected a reviewed card.');

            $days = (int) floor(($card->due->getTimestamp() - $lastReview->getTimestamp()) / 86400);
            self::assertLessThanOrEqual(100, $days);
        }
    }

    public function testStabilityNeverDropsBelowTheFloor(): void
    {
        $scheduler = new Scheduler();
        $card = Card::new($this->utc('2024-01-01T00:00:00'));

        for ($i = 0; $i < 200; $i++) {
            $result = $scheduler->review($card, Rating::Again, $card->due->modify('+1 day'));
            $card = $result->card;

            self::assertGreaterThanOrEqual(0.001, $card->stability);
        }
    }

    public function testSameDayHardReviewDoesNotDecreaseStability(): void
    {
        $scheduler = new Scheduler(learningSteps: []);
        $reviewDatetime = $this->utc('2026-01-01T00:00:00');

        $card = Card::new($reviewDatetime);
        $card = $scheduler->review($card, Rating::Good, $reviewDatetime)->card;
        $previousStability = $card->stability;

        $card = $scheduler->review($card, Rating::Hard, $reviewDatetime->modify('+1 minute'))->card;

        self::assertSame($previousStability, $card->stability);
    }

    public function testNoLearningStepsGoesStraightToReview(): void
    {
        $scheduler = new Scheduler(learningSteps: []);
        $now = $this->utc('2024-01-01T00:00:00');

        $card = Card::new($now);
        $card = $scheduler->review($card, Rating::Again, $now)->card;

        self::assertSame(State::Review, $card->state);

        $lastReview = $card->lastReview ?? throw new RuntimeException('Expected a reviewed card.');
        $days = (int) floor(($card->due->getTimestamp() - $lastReview->getTimestamp()) / 86400);
        self::assertGreaterThanOrEqual(1, $days);
    }

    public function testNoRelearningStepsStaysInReview(): void
    {
        $scheduler = new Scheduler(relearningSteps: []);
        $now = $this->utc('2024-01-01T00:00:00');

        $card = Card::new($now);
        $card = $scheduler->review($card, Rating::Good, $now)->card;
        self::assertSame(State::Learning, $card->state);

        $card = $scheduler->review($card, Rating::Good, $card->due)->card;
        self::assertSame(State::Review, $card->state);

        $card = $scheduler->review($card, Rating::Again, $card->due)->card;
        self::assertSame(State::Review, $card->state);
    }

    public function testHardOnASingleLearningStepMultipliesByOneAndAHalf(): void
    {
        $scheduler = new Scheduler(learningSteps: [600]);
        $card = Card::new($this->utc('2024-01-01T00:00:00'));
        $initialDue = $card->due;

        $card = $scheduler->review($card, Rating::Hard, $card->due)->card;

        self::assertSame(State::Learning, $card->state);
        self::assertSame(900, $card->due->getTimestamp() - $initialDue->getTimestamp());
    }

    public function testHardOnTheSecondOfTwoLearningStepsUsesTheStepItself(): void
    {
        $scheduler = new Scheduler(learningSteps: [60, 600]);
        $card = Card::new($this->utc('2024-01-01T00:00:00'));

        $card = $scheduler->review($card, Rating::Good, $card->due)->card;
        self::assertSame(1, $card->step);

        $dueAfterFirst = $card->due;
        $card = $scheduler->review($card, Rating::Hard, $card->due)->card;

        self::assertSame(State::Learning, $card->state);
        self::assertSame(1, $card->step);
        self::assertSame(600, $card->due->getTimestamp() - $dueAfterFirst->getTimestamp());
    }

    /**
     * PHP's round() defaults to half-away-from-zero; Python's round() (used
     * throughout py-fsrs) is half-to-even. They only disagree exactly on an
     * N.5 boundary where N is even — reachable here because Hard's
     * single-step interval is the average of two learning steps, and two
     * whole-second step lengths can sum to an odd number of seconds.
     * (60 + 601) / 2 = 330.5: Python rounds to 330 (even), naive PHP
     * round() would give 331.
     */
    public function testHardStepAveragingRoundsHalfToEvenLikePython(): void
    {
        $scheduler = new Scheduler(learningSteps: [60, 601]);
        $card = Card::new($this->utc('2024-01-01T00:00:00'));
        $initialDue = $card->due;

        $card = $scheduler->review($card, Rating::Hard, $card->due)->card;

        self::assertSame(State::Learning, $card->state);
        self::assertSame(330, $card->due->getTimestamp() - $initialDue->getTimestamp());
    }

    public function testFullLearnRelearnReviewCycleTransitionsCorrectly(): void
    {
        $scheduler = new Scheduler(enableFuzzing: false);
        $card = Card::new($this->utc('2024-01-01T00:00:00'));

        $card = $scheduler->review($card, Rating::Good, $card->due)->card;
        self::assertSame(State::Learning, $card->state);

        $card = $scheduler->review($card, Rating::Good, $card->due)->card;
        self::assertSame(State::Review, $card->state);

        $card = $scheduler->review($card, Rating::Again, $card->due)->card;
        self::assertSame(State::Relearning, $card->state);
        self::assertSame(0, $card->step);

        $card = $scheduler->review($card, Rating::Again, $card->due)->card;
        self::assertSame(State::Relearning, $card->state);
        self::assertSame(0, $card->step);

        $card = $scheduler->review($card, Rating::Good, $card->due)->card;
        self::assertSame(State::Review, $card->state);
        self::assertNull($card->step);
    }

    public function testRetrievabilityStaysWithinBoundsAcrossAllStates(): void
    {
        $scheduler = new Scheduler();
        $card = Card::new($this->utc('2024-01-01T00:00:00'));

        self::assertSame(0.0, $scheduler->retrievabilityAt($card, $card->due));

        foreach ([Rating::Good, Rating::Good, Rating::Again] as $rating) {
            $card = $scheduler->review($card, $rating, $card->due)->card;
            $retrievability = $scheduler->retrievabilityAt($card, $card->due);

            self::assertGreaterThanOrEqual(0.0, $retrievability);
            self::assertLessThanOrEqual(1.0, $retrievability);
        }

        self::assertSame(State::Relearning, $card->state);
    }

    private function utc(string $time): DateTimeImmutable
    {
        return new DateTimeImmutable($time, new DateTimeZone('UTC'));
    }
}
