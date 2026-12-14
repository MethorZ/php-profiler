# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.0.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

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

