# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.0.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

## [2.0.1] - 2026-12-15

### Changed

- Copyright holder in LICENSE is now MethorZ.

## [2.0.0] - 2026-12-15

Major release: `FileStorage` writes different file names, so metrics stored by 1.x under the old names are no longer found. See [UPGRADE.md](UPGRADE.md).

### Security
- `SamplingProfiler::start()` no longer re-enables profiling that was disabled with `OperationProfiler::setEnabled(false)`: an unsampled operation gets a no-op profiler without touching the global flag.
- `ContextAwareProfiler` treats every environment name it does not recognise (`prod`, `live`, `staging`, ...) as production instead of enabling full profiling. Recognised names (case-insensitive, trimmed): `development`, `dev`, `local` and `testing`, `test`. `isProduction()` is true for everything else. `start()` no longer changes the global enabled flag; it returns a no-op profiler when the policy is disabled and respects a global disable.
- `MysqlQueryExplainer::explain()` no longer returns the server's error message (it can name tables, users and hosts). The `error` entry is `EXPLAIN failed (SQLSTATE xxxxx)`, or `EXPLAIN failed` without a SQLSTATE.
- `ConsoleFormatter` strips control characters (including escape sequences and line breaks) from operation, phase and count names and from warnings.
- Added `SECURITY.md` (supported versions, private reporting through GitHub security advisories).

### Fixed
- `JsonFormatter::format()` no longer fails with a `TypeError` for `NAN`, `INF` or invalid UTF-8: non-finite floats are written as `null`, invalid UTF-8 is replaced by U+FFFD, and values JSON cannot represent throw a `ProfilingException`.
- `ConsoleFormatter` no longer fails with `DivisionByZeroError` when the total is `0.0`; phase percentages are `0.0%` then. It throws a `ProfilingException` for a `phases`, `memory`, `counts` or `context` entry that is not an array and for non-numeric memory and count values, as `MetricsComparator` and `MetricsCollector` do for their inputs.
- `FileStorage::clear()` no longer leaves files behind when the storage path contains `[`, `]`, `*` or `?`, and also removes the file of an empty key and dangling symlinks. It never follows symlinks.
- `FileStorage::delete()` and `clear()` throw a `RuntimeException` when a file cannot be removed instead of ignoring the failure.
- `MysqlQueryExplainer::getSuggestions()` reports "No index used" when EXPLAIN shows `key` NULL with possible keys (the check never matched before).
- `PerformanceMonitor` treats a memory limit that parses to 0 or less (including `-1`) as unlimited instead of dividing by it.
- `MetricsComparator::compare()` and `MetricsCollector::aggregate()` throw a `ProfilingException` for a non-array `phases`, `counts` or `memory` entry instead of a `TypeError` or silent zero.

### Changed
- **BREAKING:** `FileStorage` file names are collision-free: every character of a key other than letters, digits, `_` and `-` is written as `%` and two uppercase hex digits (`a.b` is `a%2Eb.json`, `a/b` is `a%2Fb.json`). Before, all of them became `_`, so `a.b` and `a_b` shared a file. Keys that only contain letters, digits, `_` and `-` keep their file name and stay readable. Files written under the old names for other keys are no longer found: rename them (`a_b.json` to the new name of the original key) or store the metrics again.
- `NullProfiler` moved to its own file (`src/NullProfiler.php`, PSR-4 autoloadable). It stays `@internal`.
- `QueryExplainer` documents `explain()` results and `needsOptimization()`/`getSuggestions()` input as `array<array-key, mixed>` (a list of EXPLAIN rows, or an `error` entry).
- `MetricsComparator::compare()` documents its result as a typed array shape.
- PHPStan level 9 runs without ignores for `src/`; the blanket ignore patterns are replaced by three narrow ones for tests.
- PHPUnit fails on risky tests (`failOnRisky`).
- The release workflow installs dependencies once (the redundant first `--no-dev` install is gone).
- `ext-pdo` is suggested for `MysqlQueryExplainer`.

## [1.2.0] - 2026-12-14

### Security
- `MysqlQueryExplainer::explain()` no longer sends the query through `PDO::query()`, which allowed stacked statements. It uses a native (non-emulated) prepared statement and returns an `error` entry for queries containing `ANALYZE` or a semicolon other than a trailing one (also inside string literals or comments). Pass trusted SQL only.
- `FileStorage` creates directories with mode 0700 and files with mode 0600, writes through a temporary file followed by a rename, and refuses symlinked metric files (`store()` and `retrieve()` throw, `has()` returns `false`). Existing directories keep their permissions, and existing files keep theirs until they are stored again.

### Changed
- PHP requirement raised to `~8.4.28 || ~8.5.13 || ~8.6.0` (8.4.28 and 8.5.13 are security releases). PHP 8.6 is now supported.
- Updated development dependencies: phpunit/phpunit ^13.5, phpstan/phpstan ^2.4, slevomat/coding-standard ^8.32, squizlabs/php_codesniffer ^4.0.4.

## [1.1.0] - 2026-10-22

### Changed
- PHP requirement raised to `~8.4.27 || ~8.5.12` (releases patched for php2shell: CVE-2026-109618, CVE-2026-109619). PHP 8.2 and 8.3 are no longer supported.
- Updated development dependencies: phpunit/phpunit ^13.4, phpstan/phpstan ^2.3 (from 1.x), squizlabs/php_codesniffer ^4.0.1 (from 3.x), slevomat/coding-standard ^8.31.
- PHPStan analyses against the runtime PHP version (removed the `phpVersion: 80200` pin).
- `MetricsComparator`, `MetricsCollector` and `ConsoleFormatter` throw `ProfilingException` for non-numeric metric values instead of a PHP `TypeError`. Numeric strings are still accepted.

## [1.0.1] - 2025-12-14

### Fixed
- Type errors in the `ProfilesOperations` trait.
- Floating-point precision in timing tests (`assertEqualsWithDelta`).
- Namespace reference in `ContextAwareProfilerTest` and protected method access in `RealWorldUsageTest`.

### Changed
- CI uploads coverage to Codecov with a token; removed deprecated PHPStan options and strict coverage requirements from the PHPUnit configuration.
- Examples use a generic `UserRepository` and no longer reference a specific project.

## [1.0.0] - 2025-12-10

### Added
- Initial release v1.0.0
- **Core Profiling**:
  - `OperationProfiler` for timing operations with checkpoint support
  - `Timer` abstraction for precise timing measurements
  - `MetricBag` for storing and accessing metrics
  - Memory profiling (current, peak, delta)
  - Global enable/disable for zero production overhead

- **Advanced Features**:
  - `MetricsCollector` with percentile calculations (P50, P75, P90, P95, P99)
  - `MetricsComparator` for before/after performance analysis
  - `SamplingProfiler` for production use with configurable sampling rates
  - `ContextAwareProfiler` for environment-based auto-configuration
  - `PerformanceMonitor` for threshold-based warnings

- **Storage & Analysis**:
  - Persistent storage interface with `FileStorage` and `MemoryStorage` implementations
  - MySQL query analyzer with `MysqlQueryExplainer`
  - Automatic EXPLAIN for slow queries with optimization suggestions

- **Integration**:
  - `ProfilesOperations` trait for easy repository/service integration
  - `ConsoleFormatter` and `JsonFormatter` for output formatting
  - GitHub Actions CI/CD workflows
  - Comprehensive test coverage (unit + integration)

- **Quality Assurance**:
  - PHPStan level 9 static analysis
  - PSR-12 code style compliance
  - PHP 8.2+ support with modern features

