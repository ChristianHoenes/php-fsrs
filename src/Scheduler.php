<?php

declare(strict_types=1);

namespace PhpFsrs;

use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;
use LogicException;

/**
 * The FSRS-6 scheduler.
 *
 * Pure and stateless: given a Card, a Rating and a point in time, it
 * computes a new Card and a ReviewLog. It never mutates its input and it
 * never touches a database, the network, or anything outside PHP.
 *
 * All the update rules below (initial stability/difficulty, difficulty
 * update with linear damping and mean reversion, post-recall and
 * post-lapse stability, same-day/short-term stability, and the
 * retrievability/forgetting curve) are a direct, formula-for-formula port
 * of the reference implementation:
 * https://github.com/open-spaced-repetition/py-fsrs/blob/main/fsrs/scheduler.py
 * Cross-checked against:
 * https://github.com/open-spaced-repetition/awesome-fsrs/wiki/The-Algorithm
 */
final class Scheduler
{
    /**
     * Fuzz factor bands, keyed by the interval range (in days) they apply to.
     * Source: py-fsrs FUZZ_RANGES (fsrs/scheduler.py).
     *
     * @var list<array{start: float, end: float, factor: float}>
     */
    private const FUZZ_RANGES = [
        ['start' => 2.5, 'end' => 7.0, 'factor' => 0.15],
        ['start' => 7.0, 'end' => 20.0, 'factor' => 0.1],
        ['start' => 20.0, 'end' => INF, 'factor' => 0.05],
    ];

    private readonly Parameters $parameters;

    /** @var list<int> Learning steps, in seconds. */
    private readonly array $learningSteps;

    /** @var list<int> Relearning steps, in seconds. */
    private readonly array $relearningSteps;

    /**
     * @param array<int, int> $learningSteps Small steps, in seconds, that schedule
     *     a card in the Learning state.
     * @param array<int, int> $relearningSteps Small steps, in seconds, that schedule
     *     a card in the Relearning state.
     */
    public function __construct(
        ?Parameters $parameters = null,
        private readonly float $desiredRetention = 0.9,
        array $learningSteps = [60, 600],
        array $relearningSteps = [600],
        private readonly int $maximumInterval = 36500,
        private readonly bool $enableFuzzing = true,
    ) {
        $this->parameters = $parameters ?? Parameters::default();
        $this->learningSteps = array_values($learningSteps);
        $this->relearningSteps = array_values($relearningSteps);
    }

    /**
     * Reviews a card with the given rating at the given time.
     *
     * @throws InvalidArgumentException If $now is not in UTC.
     */
    public function review(
        Card $card,
        Rating $rating,
        ?DateTimeImmutable $now = null,
        ?int $reviewDurationMs = null,
    ): ReviewResult {
        $now ??= $this->utcNow();
        $this->assertUtc($now);

        $daysSinceLastReview = $card->lastReview !== null
            ? $this->daysBetween($card->lastReview, $now)
            : null;

        [$state, $step, $stability, $difficulty, $intervalSeconds] = match ($card->state) {
            State::Learning => $this->applyLearning($card, $rating, $now, $daysSinceLastReview),
            State::Review => $this->applyReview($card, $rating, $now, $daysSinceLastReview),
            State::Relearning => $this->applyRelearning($card, $rating, $now, $daysSinceLastReview),
        };

        if ($this->enableFuzzing && $state === State::Review) {
            $intervalSeconds = (int) round($this->fuzzedIntervalDays(intdiv($intervalSeconds, 86400)) * 86400);
        }

        $due = $now->modify(sprintf('+%d seconds', $intervalSeconds));

        $newCard = new Card($state, $step, $stability, $difficulty, $due, $now);
        $log = new ReviewLog($rating, $now, $reviewDurationMs);

        return new ReviewResult($newCard, $log);
    }

    /**
     * Computes all four possible outcomes of reviewing a card, without
     * mutating it. Useful for showing a learner what each rating would do.
     *
     * @return array<int, ReviewResult> Keyed by Rating::value.
     */
    public function preview(Card $card, ?DateTimeImmutable $now = null): array
    {
        $now ??= $this->utcNow();

        $results = [];
        foreach (Rating::cases() as $rating) {
            $results[$rating->value] = $this->review($card, $rating, $now);
        }

        return $results;
    }

    /**
     * Calculates a card's retrievability (recall probability, 0..1) at an
     * arbitrary point in time, past or future, without changing the card.
     *
     * Source: py-fsrs Scheduler.get_card_retrievability (fsrs/scheduler.py).
     */
    public function retrievabilityAt(Card $card, DateTimeImmutable $at): float
    {
        if ($card->lastReview === null || $card->stability === null) {
            return 0.0;
        }

        $this->assertUtc($at);

        $elapsedDays = max(0, $this->daysBetween($card->lastReview, $at));

        return (1 + $this->parameters->factor * $elapsedDays / $card->stability) ** $this->parameters->decay;
    }

    /**
     * @return array{0: State, 1: ?int, 2: float, 3: float, 4: int}
     */
    private function applyLearning(Card $card, Rating $rating, DateTimeImmutable $now, ?int $daysSinceLastReview): array
    {
        $step = $card->step ?? throw new LogicException('A card in the Learning state must have a step.');

        if ($card->stability === null || $card->difficulty === null) {
            $stability = $this->initialStability($rating);
            $difficulty = $this->initialDifficulty($rating, clamp: true);
        } elseif ($daysSinceLastReview !== null && $daysSinceLastReview < 1) {
            $stability = $this->shortTermStability($card->stability, $rating);
            $difficulty = $this->nextDifficulty($card->difficulty, $rating);
        } else {
            $retrievability = $this->retrievabilityAt($card, $now);
            $stability = $this->nextStability($card->difficulty, $card->stability, $retrievability, $rating);
            $difficulty = $this->nextDifficulty($card->difficulty, $rating);
        }

        $stepCount = count($this->learningSteps);

        if ($stepCount === 0 || ($step >= $stepCount && $rating !== Rating::Again)) {
            return [State::Review, null, $stability, $difficulty, $this->nextIntervalSeconds($stability)];
        }

        $hardInterval = fn (): int => $this->hardStepInterval($this->learningSteps, $step);

        return match ($rating) {
            Rating::Again => [State::Learning, 0, $stability, $difficulty, $this->learningSteps[0]],
            Rating::Hard => [State::Learning, $step, $stability, $difficulty, $hardInterval()],
            Rating::Good => $step + 1 === $stepCount
                ? [State::Review, null, $stability, $difficulty, $this->nextIntervalSeconds($stability)]
                : [State::Learning, $step + 1, $stability, $difficulty, $this->learningSteps[$step + 1]],
            Rating::Easy => [State::Review, null, $stability, $difficulty, $this->nextIntervalSeconds($stability)],
        };
    }

    /**
     * @return array{0: State, 1: ?int, 2: float, 3: float, 4: int}
     */
    private function applyReview(Card $card, Rating $rating, DateTimeImmutable $now, ?int $daysSinceLastReview): array
    {
        $currentStability = $card->stability
            ?? throw new LogicException('A card in the Review state must have a stability.');
        $currentDifficulty = $card->difficulty
            ?? throw new LogicException('A card in the Review state must have a difficulty.');

        if ($daysSinceLastReview !== null && $daysSinceLastReview < 1) {
            $stability = $this->shortTermStability($currentStability, $rating);
        } else {
            $retrievability = $this->retrievabilityAt($card, $now);
            $stability = $this->nextStability($currentDifficulty, $currentStability, $retrievability, $rating);
        }

        $difficulty = $this->nextDifficulty($currentDifficulty, $rating);

        if ($rating === Rating::Again) {
            if (count($this->relearningSteps) === 0) {
                return [State::Review, null, $stability, $difficulty, $this->nextIntervalSeconds($stability)];
            }

            return [State::Relearning, 0, $stability, $difficulty, $this->relearningSteps[0]];
        }

        return [State::Review, null, $stability, $difficulty, $this->nextIntervalSeconds($stability)];
    }

    /**
     * @return array{0: State, 1: ?int, 2: float, 3: float, 4: int}
     */
    private function applyRelearning(
        Card $card,
        Rating $rating,
        DateTimeImmutable $now,
        ?int $daysSinceLastReview,
    ): array {
        $step = $card->step
            ?? throw new LogicException('A card in the Relearning state must have a step.');
        $currentStability = $card->stability
            ?? throw new LogicException('A card in the Relearning state must have a stability.');
        $currentDifficulty = $card->difficulty
            ?? throw new LogicException('A card in the Relearning state must have a difficulty.');

        if ($daysSinceLastReview !== null && $daysSinceLastReview < 1) {
            $stability = $this->shortTermStability($currentStability, $rating);
            $difficulty = $this->nextDifficulty($currentDifficulty, $rating);
        } else {
            $retrievability = $this->retrievabilityAt($card, $now);
            $stability = $this->nextStability($currentDifficulty, $currentStability, $retrievability, $rating);
            $difficulty = $this->nextDifficulty($currentDifficulty, $rating);
        }

        $stepCount = count($this->relearningSteps);

        if ($stepCount === 0 || ($step >= $stepCount && $rating !== Rating::Again)) {
            return [State::Review, null, $stability, $difficulty, $this->nextIntervalSeconds($stability)];
        }

        $hardInterval = fn (): int => $this->hardStepInterval($this->relearningSteps, $step);

        return match ($rating) {
            Rating::Again => [State::Relearning, 0, $stability, $difficulty, $this->relearningSteps[0]],
            Rating::Hard => [State::Relearning, $step, $stability, $difficulty, $hardInterval()],
            Rating::Good => $step + 1 === $stepCount
                ? [State::Review, null, $stability, $difficulty, $this->nextIntervalSeconds($stability)]
                : [State::Relearning, $step + 1, $stability, $difficulty, $this->relearningSteps[$step + 1]],
            Rating::Easy => [State::Review, null, $stability, $difficulty, $this->nextIntervalSeconds($stability)],
        };
    }

    /**
     * @param list<int> $steps
     */
    private function hardStepInterval(array $steps, int $step): int
    {
        if ($step === 0 && count($steps) === 1) {
            return $this->roundHalfEven($steps[0] * 1.5);
        }

        if ($step === 0 && count($steps) >= 2) {
            return $this->roundHalfEven(($steps[0] + $steps[1]) / 2.0);
        }

        return $steps[$step];
    }

    private function clampDifficulty(float $difficulty): float
    {
        return min(max($difficulty, Parameters::MIN_DIFFICULTY), Parameters::MAX_DIFFICULTY);
    }

    private function clampStability(float $stability): float
    {
        return max($stability, Parameters::STABILITY_MIN);
    }

    private function initialStability(Rating $rating): float
    {
        return $this->clampStability($this->parameters->get($rating->value - 1));
    }

    private function initialDifficulty(Rating $rating, bool $clamp): float
    {
        $difficulty = $this->parameters->get(4) - (M_E ** ($this->parameters->get(5) * ($rating->value - 1))) + 1;

        return $clamp ? $this->clampDifficulty($difficulty) : $difficulty;
    }

    private function nextIntervalSeconds(float $stability): int
    {
        $retentionTerm = ($this->desiredRetention ** (1 / $this->parameters->decay)) - 1;
        $days = ($stability / $this->parameters->factor) * $retentionTerm;
        $days = $this->roundHalfEven($days);
        $days = max($days, 1);
        $days = min($days, $this->maximumInterval);

        return $days * 86400;
    }

    private function shortTermStability(float $stability, Rating $rating): float
    {
        $increase = (M_E ** ($this->parameters->get(17) * ($rating->value - 3 + $this->parameters->get(18))))
            * ($stability ** -$this->parameters->get(19));

        if ($rating !== Rating::Again) {
            $increase = max($increase, 1.0);
        }

        return $this->clampStability($stability * $increase);
    }

    private function nextDifficulty(float $difficulty, Rating $rating): float
    {
        $linearDamping = fn (float $delta, float $difficulty): float
            => (10.0 - $difficulty) * $delta / 9.0;

        $meanReversion = fn (float $a, float $b): float
            => $this->parameters->get(7) * $a + (1 - $this->parameters->get(7)) * $b;

        $arg1 = $this->initialDifficulty(Rating::Easy, clamp: false);

        $deltaDifficulty = -($this->parameters->get(6) * ($rating->value - 3));
        $arg2 = $difficulty + $linearDamping($deltaDifficulty, $difficulty);

        return $this->clampDifficulty($meanReversion($arg1, $arg2));
    }

    private function nextStability(float $difficulty, float $stability, float $retrievability, Rating $rating): float
    {
        $next = $rating === Rating::Again
            ? $this->nextForgetStability($difficulty, $stability, $retrievability)
            : $this->nextRecallStability($difficulty, $stability, $retrievability, $rating);

        return $this->clampStability($next);
    }

    private function nextForgetStability(float $difficulty, float $stability, float $retrievability): float
    {
        $longTerm = $this->parameters->get(11)
            * ($difficulty ** -$this->parameters->get(12))
            * ((($stability + 1) ** $this->parameters->get(13)) - 1)
            * (M_E ** ((1 - $retrievability) * $this->parameters->get(14)));

        $shortTerm = $stability / (M_E ** ($this->parameters->get(17) * $this->parameters->get(18)));

        return min($longTerm, $shortTerm);
    }

    private function nextRecallStability(
        float $difficulty,
        float $stability,
        float $retrievability,
        Rating $rating,
    ): float {
        $hardPenalty = $rating === Rating::Hard ? $this->parameters->get(15) : 1.0;
        $easyBonus = $rating === Rating::Easy ? $this->parameters->get(16) : 1.0;

        return $stability * (
            1
            + (M_E ** $this->parameters->get(8))
            * (11 - $difficulty)
            * ($stability ** -$this->parameters->get(9))
            * ((M_E ** ((1 - $retrievability) * $this->parameters->get(10))) - 1)
            * $hardPenalty
            * $easyBonus
        );
    }

    /**
     * Source: py-fsrs Scheduler._get_fuzzed_interval (fsrs/scheduler.py).
     */
    private function fuzzedIntervalDays(int $intervalDays): int
    {
        if ($intervalDays < 2.5) {
            return $intervalDays;
        }

        $delta = 1.0;
        foreach (self::FUZZ_RANGES as $range) {
            $delta += $range['factor'] * max(min((float) $intervalDays, $range['end']) - $range['start'], 0.0);
        }

        $minInterval = max(2, $this->roundHalfEven($intervalDays - $delta));
        $maxInterval = min($this->roundHalfEven($intervalDays + $delta), $this->maximumInterval);
        $minInterval = min($minInterval, $maxInterval);

        // mt_getrandmax() + 1 keeps the draw in [0, 1), matching the range of
        // Python's random.random() used by py-fsrs's reference _get_fuzzed_interval
        // (mt_rand() / mt_getrandmax() would let the draw reach exactly 1.0).
        $draw = (mt_rand() / (mt_getrandmax() + 1)) * ($maxInterval - $minInterval + 1) + $minInterval;
        $fuzzed = $this->roundHalfEven($draw);

        return min($fuzzed, $this->maximumInterval);
    }

    /**
     * Rounds like Python's built-in round(): half-to-even, not PHP's
     * default half-away-from-zero. py-fsrs's formulas were fitted and
     * tested against Python's rounding, so matching it here avoids an
     * off-by-one day on the (rare, but reachable) exact N.5 boundary.
     */
    private function roundHalfEven(float $value): int
    {
        return (int) round($value, 0, PHP_ROUND_HALF_EVEN);
    }

    private function daysBetween(DateTimeImmutable $from, DateTimeImmutable $to): int
    {
        return (int) floor(($to->getTimestamp() - $from->getTimestamp()) / 86400);
    }

    private function utcNow(): DateTimeImmutable
    {
        return new DateTimeImmutable('now', new DateTimeZone('UTC'));
    }

    private function assertUtc(DateTimeImmutable $dt): void
    {
        // Compare the actual UTC offset, not the timezone name: a
        // DateTimeImmutable built from a Unix timestamp (e.g. `new
        // DateTimeImmutable('@' . $timestamp)`) or via
        // DateTime::createFromFormat('U', ...) carries a numeric "+00:00"
        // offset timezone rather than the named "UTC" zone, even though it
        // represents the same instant. Name-string comparison would wrongly
        // reject those, so check the offset instead.
        if ($dt->getOffset() !== 0) {
            throw new InvalidArgumentException('DateTimeImmutable must be in UTC.');
        }
    }
}
