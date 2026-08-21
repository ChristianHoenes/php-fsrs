# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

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
- Reference-vector tests ported from py-fsrs's own test suite.
- Property-based tests for the core FSRS invariants.
