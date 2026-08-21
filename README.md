# php-fsrs

A standalone PHP port of the [Free Spaced Repetition Scheduler (FSRS)](https://github.com/open-spaced-repetition), version 6.

This library is **the scheduler and nothing else**. It has no idea what a
database is, has never heard of HTTP, and does not know or care what's
written on your flashcards. You give it a memory state and a rating; it
gives you back a new memory state. That's the whole contract.

```php
use PhpFsrs\Card;
use PhpFsrs\Rating;
use PhpFsrs\Scheduler;

$scheduler = new Scheduler();

$card = Card::new();
$result = $scheduler->review($card, Rating::Good);

$result->card; // the new memory state — store this
$result->log;  // what happened during this review
```

## Installation

```bash
composer require christianhoenes/php-fsrs
```

Requires PHP 8.2 or later.

## Core concepts

FSRS models a card's memory state with three numbers:

- **Stability (S)** — how many days the memory is expected to hold up.
  Only changes on a review.
- **Difficulty (D)** — how hard this card is for this learner, on a scale
  of 1–10. Only changes on a review.
- **Retrievability (R)** — the current probability of successful recall,
  0–1. Derived from S and elapsed time. Never stored — always recomputed.

FSRS-6 uses 21 trainable weights to relate these to each other.

## No optimizer here

**This library does not train FSRS weights.** Fitting the 21 parameters to
a learner's review history requires gradient descent over their review
logs, and that job belongs to Python or Rust, not PHP. This is a deliberate
scope decision, not a missing feature — use the
[official FSRS optimizer](https://github.com/open-spaced-repetition/fsrs-optimizer)
(or `py-fsrs`'s optimizer) to produce a `Parameters` array, then hand it to
this library:

```php
use PhpFsrs\Parameters;
use PhpFsrs\Scheduler;

$parameters = new Parameters([/* 21 trained weights */]);
$scheduler = new Scheduler($parameters);
```

If you don't have trained weights yet, `Parameters::default()` (used
automatically when you don't pass one) gives you the FSRS-6 defaults, which
are a reasonable starting point for a brand-new deck.

## Usage

### Reviewing a card

```php
use DateTimeImmutable;
use PhpFsrs\Card;
use PhpFsrs\Rating;
use PhpFsrs\Scheduler;

$scheduler = new Scheduler();
$card = Card::new();

$now = new DateTimeImmutable('now', new DateTimeZone('UTC'));
$result = $scheduler->review($card, Rating::Good, $now);

$newCard = $result->card;
echo $newCard->due->format(DATE_ATOM);
```

All `DateTimeImmutable` instances passed to or returned by this library are
in UTC. Time zone handling is the consuming application's job.

### Cram mode, for free

`Card` is an immutable value object and `Scheduler::review()` never mutates
its input — it returns a new `Card`. If you discard the result, the
original card is untouched. That's the entire implementation of "let a
student cram before an exam without messing up their real spaced-repetition
schedule": just don't save the result.

### Previewing all four outcomes

Useful for showing a learner what each button does before they press it:

```php
$preview = $scheduler->preview($card);

foreach (Rating::cases() as $rating) {
    $outcome = $preview[$rating->value];
    echo $rating->name . ': due ' . $outcome->card->due->format(DATE_ATOM) . PHP_EOL;
}
```

### Retrievability at an arbitrary time

You can ask for recall probability at any point in time — past, present,
or future — without touching the card. This is what you need to prioritize
cards ahead of a known exam date:

```php
$examDay = new DateTimeImmutable('2026-06-15T00:00:00', new DateTimeZone('UTC'));
$probabilityOfRecallOnExamDay = $scheduler->retrievabilityAt($card, $examDay);
```

### Configuring the scheduler

```php
$scheduler = new Scheduler(
    parameters: Parameters::default(),
    desiredRetention: 0.9,
    learningSteps: [60, 600],      // seconds: 1 minute, 10 minutes
    relearningSteps: [600],        // seconds: 10 minutes
    maximumInterval: 36500,        // days
    enableFuzzing: true,
);
```

Set `enableFuzzing: false` for deterministic, reproducible scheduling —
this is what the test suite does.

## API overview

| Type | Purpose |
| --- | --- |
| `Card` | Immutable memory state: state, step, stability, difficulty, due, last review. |
| `Rating` | `Again` \| `Hard` \| `Good` \| `Easy` |
| `State` | `Learning` \| `Review` \| `Relearning` |
| `Parameters` | Validated container for the 21 FSRS-6 weights. |
| `Scheduler` | `review()`, `preview()`, `retrievabilityAt()`. |
| `ReviewLog` | What rating was given, and when. |
| `ReviewResult` | The `card` and `log` produced by a review. |

## What this library does not do

No parameter optimizer, no database integration, no Anki import, no card
or deck management, no HTTP layer. All of that belongs in the application
consuming this library. If an idea is "useful, but not scheduling," it
doesn't belong here.

## Development

```bash
composer install
composer test   # PHPUnit
composer stan   # PHPStan, level max
```

The scheduler is verified against fixed test vectors taken from
[py-fsrs](https://github.com/open-spaced-repetition/py-fsrs)'s own test
suite (see `tests/Unit/ReferenceVectorsTest.php`), plus property-based
tests asserting the core FSRS invariants (stability growth, difficulty
bounds, monotonic retrievability decay, valid scheduling dates).

## Acknowledgements

FSRS was created by Jarrett Ye and is developed by the
[Open Spaced Repetition](https://github.com/open-spaced-repetition)
community. This library is a grateful port of their work — see
[`NOTICE.md`](NOTICE.md) for details and attribution.

## License

MIT — see [`LICENSE`](LICENSE).
