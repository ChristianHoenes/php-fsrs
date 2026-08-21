<?php

declare(strict_types=1);

namespace PhpFsrs\Tests\Unit;

use DateTimeImmutable;
use DateTimeZone;
use PhpFsrs\Card;
use PhpFsrs\Rating;
use PhpFsrs\Scheduler;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * Invariants the scheduler must uphold regardless of input, as required by
 * CLAUDE.md: S grows monotonically after Good, D stays in [1, 10], R falls
 * monotonically with elapsed time, and due never precedes last_review.
 */
final class PropertyTest extends TestCase
{
    public function testStabilityGrowsMonotonicallyAfterRepeatedGood(): void
    {
        $scheduler = new Scheduler(enableFuzzing: false);
        $card = Card::new($this->utc('2024-01-01T00:00:00'));
        $now = $this->utc('2024-01-01T00:00:00');

        $stabilities = [];
        for ($i = 0; $i < 12; $i++) {
            $result = $scheduler->review($card, Rating::Good, $now);
            $card = $result->card;
            $stabilities[] = $card->stability;
            $now = $card->due;
        }

        for ($i = 1; $i < count($stabilities); $i++) {
            self::assertGreaterThanOrEqual(
                $stabilities[$i - 1],
                $stabilities[$i],
                "Stability must not decrease after a Good rating (step {$i})."
            );
        }
    }

    public function testDifficultyStaysWithinBounds(): void
    {
        $scheduler = new Scheduler(enableFuzzing: false);
        $card = Card::new($this->utc('2024-01-01T00:00:00'));
        $now = $this->utc('2024-01-01T00:00:00');

        $ratings = [
            Rating::Again, Rating::Hard, Rating::Good, Rating::Easy,
            Rating::Again, Rating::Again, Rating::Good, Rating::Good,
            Rating::Easy, Rating::Easy, Rating::Hard, Rating::Again,
        ];

        foreach ($ratings as $rating) {
            $result = $scheduler->review($card, $rating, $now);
            $card = $result->card;

            self::assertGreaterThanOrEqual(1.0, $card->difficulty);
            self::assertLessThanOrEqual(10.0, $card->difficulty);

            $now = $card->due;
        }
    }

    public function testRetrievabilityFallsMonotonicallyOverTime(): void
    {
        $scheduler = new Scheduler();
        $reviewedAt = $this->utc('2024-01-01T00:00:00');

        $card = Card::new($reviewedAt);
        $card = $scheduler->review($card, Rating::Good, $reviewedAt)->card;
        $lastReview = $card->lastReview ?? throw new RuntimeException('Expected a reviewed card.');

        $previous = 1.0;
        for ($days = 0; $days <= 60; $days += 5) {
            $retrievability = $scheduler->retrievabilityAt($card, $lastReview->modify("+{$days} days"));

            self::assertLessThanOrEqual($previous, $retrievability);
            self::assertGreaterThanOrEqual(0.0, $retrievability);
            self::assertLessThanOrEqual(1.0, $retrievability);

            $previous = $retrievability;
        }
    }

    public function testDueNeverPrecedesLastReview(): void
    {
        $scheduler = new Scheduler();
        $card = Card::new($this->utc('2024-01-01T00:00:00'));
        $now = $this->utc('2024-01-01T00:00:00');

        $ratings = [Rating::Again, Rating::Hard, Rating::Good, Rating::Easy, Rating::Good, Rating::Again];

        foreach ($ratings as $rating) {
            $result = $scheduler->review($card, $rating, $now);
            $card = $result->card;
            $lastReview = $card->lastReview ?? throw new RuntimeException('Expected a reviewed card.');

            self::assertGreaterThanOrEqual($lastReview->getTimestamp(), $card->due->getTimestamp());

            $now = $card->due;
        }
    }

    private function utc(string $time): DateTimeImmutable
    {
        return new DateTimeImmutable($time, new DateTimeZone('UTC'));
    }
}
