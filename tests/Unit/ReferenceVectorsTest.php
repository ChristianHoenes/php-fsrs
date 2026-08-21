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
 * Verifies the scheduler against fixed test vectors taken verbatim from the
 * reference implementation's own test suite, to catch any drift introduced
 * while porting the formulas from Python to PHP.
 *
 * Source: https://github.com/open-spaced-repetition/py-fsrs/blob/main/tests/test_basic.py
 * (TestPyFSRS.test_review_card, test_memo_state, test_repeated_correct_reviews)
 */
final class ReferenceVectorsTest extends TestCase
{
    public function testIntervalHistoryMatchesPyFsrs(): void
    {
        $scheduler = new Scheduler(enableFuzzing: false);

        $card = Card::new($this->utc('2022-11-29T12:30:00'));
        $reviewDatetime = $this->utc('2022-11-29T12:30:00');

        $ratings = [
            Rating::Good, Rating::Good, Rating::Good, Rating::Good, Rating::Good, Rating::Good,
            Rating::Again, Rating::Again,
            Rating::Good, Rating::Good, Rating::Good, Rating::Good, Rating::Good,
        ];

        $ivlHistory = [];
        foreach ($ratings as $rating) {
            $result = $scheduler->review($card, $rating, $reviewDatetime);
            $card = $result->card;

            $lastReview = $card->lastReview ?? throw new RuntimeException('Expected a reviewed card.');
            $ivlHistory[] = (int) floor(
                ($card->due->getTimestamp() - $lastReview->getTimestamp()) / 86400
            );

            $reviewDatetime = $card->due;
        }

        self::assertSame([0, 2, 11, 46, 163, 498, 0, 0, 2, 4, 7, 12, 21], $ivlHistory);
    }

    public function testMemoryStateMatchesPyFsrs(): void
    {
        $scheduler = new Scheduler();

        $ratings = [Rating::Again, Rating::Good, Rating::Good, Rating::Good, Rating::Good, Rating::Good];
        $ivlHistory = [0, 0, 1, 3, 8, 21];

        $card = Card::new($this->utc('2022-11-29T12:30:00'));
        $reviewDatetime = $this->utc('2022-11-29T12:30:00');

        foreach ($ratings as $i => $rating) {
            $reviewDatetime = $reviewDatetime->modify('+' . $ivlHistory[$i] . ' days');
            $card = $scheduler->review($card, $rating, $reviewDatetime)->card;
        }

        self::assertEqualsWithDelta(53.62691, $card->stability, 1e-4);
        self::assertEqualsWithDelta(6.3574867, $card->difficulty, 1e-4);
    }

    public function testDifficultyConvergesToOneWithRepeatedEasy(): void
    {
        $scheduler = new Scheduler(enableFuzzing: false);
        $card = Card::new($this->utc('2022-11-29T12:30:00'));

        for ($i = 0; $i < 10; $i++) {
            $dt = $this->utc('2022-11-29T12:30:00')->modify('+' . $i . ' microseconds');
            $card = $scheduler->review($card, Rating::Easy, $dt)->card;
        }

        self::assertSame(1.0, $card->difficulty);
    }

    private function utc(string $time): DateTimeImmutable
    {
        return new DateTimeImmutable($time, new DateTimeZone('UTC'));
    }
}
