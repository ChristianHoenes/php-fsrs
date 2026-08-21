# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html)
(see `CLAUDE.md` for this project's pre-`v1.0.0` versioning rules).

## [Unreleased]

## [0.1.0] - 2026-08-21

### Added

- Initial FSRS-6 scheduler implementation (`Scheduler`, `Parameters`, `Card`,
  `Rating`, `State`, `ReviewLog`, `ReviewResult`).
- `Scheduler::review()` for scheduling a single review.
- `Scheduler::preview()` for computing all four possible outcomes without
  mutating the card.
- `Scheduler::retrievabilityAt()` for computing recall probability at an
  arbitrary point in time.
- Configurable learning/relearning steps, desired retention, maximum
  interval, and fuzzing (on by default, deterministically disableable).
- Constructor validation on `Card` so a corrupted or hand-built memory state
  (zero/NaN/infinite stability, out-of-range difficulty, negative step)
  fails loudly instead of silently propagating NAN/INF through the
  scheduler's formulas.
- Reference-vector tests ported from py-fsrs's own test suite.
- Property-based tests for the core FSRS invariants.

### Fixed

- `assertUtc()` now checks the actual UTC offset instead of the timezone
  name, so `DateTimeImmutable` instances built from a Unix timestamp (which
  carry a `+00:00`-offset zone rather than the named `UTC` zone) are
  accepted correctly.
- Round like Python's half-to-even instead of PHP's default
  half-away-from-zero in the interval/fuzz calculations, matching
  py-fsrs's reference behavior on exact N.5-day boundaries.
- Fix the fuzz draw range to `[0, 1)`, matching Python's `random.random()`.

[Unreleased]: https://github.com/ChristianHoenes/php-fsrs/compare/v0.1.0...HEAD
[0.1.0]: https://github.com/ChristianHoenes/php-fsrs/releases/tag/v0.1.0
