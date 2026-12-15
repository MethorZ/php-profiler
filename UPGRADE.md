# Upgrade Guide

## Upgrading from v1.x to v2.0

Version 2.0 introduces a **breaking change** in `FileStorage`: file names are collision-free, so metrics that 1.x stored under the old names are no longer found. Code that calls the package does not change.

### `FileStorage` file names

Every character of a key other than letters, digits, `_` and `-` is written as `%` and two uppercase hex digits. Before, all of them became `_`, so `a.b` and `a_b` shared a file.

| Key | v1.x file | v2.0 file |
|---|---|---|
| `before` | `before.json` | `before.json` (unchanged) |
| `a_b` | `a_b.json` | `a_b.json` (unchanged) |
| `a.b` | `a_b.json` | `a%2Eb.json` |
| `a/b` | `a_b.json` | `a%2Fb.json` |

Keys that only contain letters, digits, `_` and `-` keep their file name and stay readable. Files written under the old names for other keys are no longer found by `retrieve()` and `has()`.

**What to do:**

- Rename the old files (`a_b.json` to the new name of the original key, for example `a%2Eb.json`), or store the metrics again.
- Keys that clashed in 1.x (`a.b` and `a_b` shared `a_b.json`) cannot be told apart in the old file: store them again.

### Other behaviour changes

- `ContextAwareProfiler` treats every environment name it does not recognise (`prod`, `live`, `staging`, ...) as production instead of enabling full profiling. Recognised names (case-insensitive, trimmed): `development`, `dev`, `local` and `testing`, `test`. `start()` no longer changes the global enabled flag.
- `SamplingProfiler::start()` no longer re-enables profiling that was disabled with `OperationProfiler::setEnabled(false)`.
- `MysqlQueryExplainer::explain()` returns `EXPLAIN failed (SQLSTATE xxxxx)` as `error` instead of the server's error message.
- `NullProfiler` moved to its own file (`src/NullProfiler.php`). It stays `@internal`.

The full list, including the fixes for the formatters and `FileStorage::clear()`, is in the [CHANGELOG](CHANGELOG.md).
