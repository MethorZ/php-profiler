<?php

declare(strict_types=1);

namespace MethorZ\Profiler\Database;

use PDO;
use PDOException;

use function array_key_exists;
use function array_unique;
use function is_array;
use function is_numeric;
use function is_scalar;
use function is_string;
use function preg_match;
use function rtrim;
use function sprintf;
use function str_contains;

/**
 * MySQL-specific query explainer.
 *
 * Provides EXPLAIN output and optimization suggestions for MySQL queries.
 *
 * Trusted input only: the query text is sent to the server as SQL. Never pass
 * a query that contains unescaped user input. The checks in explain() limit the
 * damage of a mistake, they do not make untrusted SQL safe.
 */
final class MysqlQueryExplainer implements QueryExplainer
{
    public function __construct(
        private readonly PDO $pdo,
    ) {
    }

    /**
     * Run EXPLAIN for a single, trusted statement using a native prepared statement.
     *
     * Any semicolon other than a trailing one and the word ANALYZE are refused,
     * even inside string literals or comments.
     *
     * @return array<array-key, mixed>
     */
    public function explain(string $query): array
    {
        $statement = rtrim($query, " \t\n\r;");

        if (str_contains($statement, ';')) {
            return ['error' => 'EXPLAIN refused: multiple statements are not allowed'];
        }

        // EXPLAIN ANALYZE executes the statement. A preceding digit is accepted as a
        // word boundary to catch versioned comments such as /*!80018ANALYZE*/.
        if (preg_match('/(?<![a-z_$])analyze(?![a-z0-9_$])/i', $statement) !== 0) {
            return ['error' => 'EXPLAIN refused: ANALYZE executes the statement'];
        }

        try {
            return $this->explainNatively($statement);
        } catch (PDOException $e) {
            // The server message can name tables, users and hosts: report the SQLSTATE only
            $sqlState = $e->errorInfo[0] ?? null;

            return [
                'error' => is_string($sqlState) && preg_match('/^[0-9A-Z]{5}$/', $sqlState) === 1
                    ? sprintf('EXPLAIN failed (SQLSTATE %s)', $sqlState)
                    : 'EXPLAIN failed',
            ];
        }
    }

    public function needsOptimization(array $explainData): bool
    {
        if (isset($explainData['error'])) {
            return false;
        }

        foreach ($this->rows($explainData) as $row) {
            // Check for common issues
            if (($row['type'] ?? null) === 'ALL') {
                return true; // Full table scan
            }

            $extra = $this->text($row, 'Extra') ?? '';

            if (str_contains($extra, 'Using filesort')) {
                return true; // Filesort detected
            }

            if (str_contains($extra, 'Using temporary')) {
                return true; // Temporary table detected
            }

            if ($this->rowCount($row) > 10000) {
                return true; // Scanning many rows
            }
        }

        return false;
    }

    public function getSuggestions(array $explainData): array
    {
        if (isset($explainData['error'])) {
            return [];
        }

        $suggestions = [];

        foreach ($this->rows($explainData) as $row) {
            $table = $this->text($row, 'table') ?? 'unknown';
            $extra = $this->text($row, 'Extra') ?? '';
            $possibleKeys = $this->text($row, 'possible_keys');
            $rowCount = $this->rowCount($row);

            if (($row['type'] ?? null) === 'ALL') {
                $suggestions[] = sprintf(
                    'Full table scan on "%s" - consider adding an index',
                    $table,
                );
            }

            // EXPLAIN reports "no index chosen" as key NULL, which isset() cannot see
            if (array_key_exists('key', $row) && $row['key'] === null && $possibleKeys !== null) {
                $suggestions[] = sprintf(
                    'No index used on "%s" despite possible keys: %s',
                    $table,
                    $possibleKeys,
                );
            }

            if (str_contains($extra, 'Using filesort')) {
                $suggestions[] = sprintf(
                    'Filesort on "%s" - consider adding an index that matches ORDER BY',
                    $table,
                );
            }

            if (str_contains($extra, 'Using temporary')) {
                $suggestions[] = sprintf(
                    'Temporary table on "%s" - may need query optimization',
                    $table,
                );
            }

            if ($rowCount > 10000) {
                $suggestions[] = sprintf(
                    'High row count on "%s": %d rows examined - consider narrowing query scope',
                    $table,
                    $rowCount,
                );
            }
        }

        return array_unique($suggestions);
    }

    /**
     * The EXPLAIN rows of the data, without entries that are not rows.
     *
     * @param array<array-key, mixed> $explainData
     *
     * @return list<array<array-key, mixed>>
     */
    private function rows(array $explainData): array
    {
        $rows = [];

        foreach ($explainData as $row) {
            if (is_array($row)) {
                $rows[] = $row;
            }
        }

        return $rows;
    }

    /**
     * @param array<array-key, mixed> $row
     */
    private function text(array $row, string $column): ?string
    {
        $value = $row[$column] ?? null;

        return is_scalar($value) ? (string) $value : null;
    }

    /**
     * @param array<array-key, mixed> $row
     */
    private function rowCount(array $row): int
    {
        $value = $row['rows'] ?? null;

        return is_numeric($value) ? (int) $value : 0;
    }

    /**
     * @return array<array-key, mixed>
     */
    private function explainNatively(string $statement): array
    {
        $emulated = $this->pdo->getAttribute(PDO::ATTR_EMULATE_PREPARES);

        // pdo_mysql ignores this option when passed to prepare(), so it is set on the connection.
        if (!$this->pdo->setAttribute(PDO::ATTR_EMULATE_PREPARES, false)) {
            return ['error' => 'EXPLAIN refused: native prepared statements are not available'];
        }

        try {
            $prepared = $this->pdo->prepare('EXPLAIN ' . $statement);

            if ($prepared === false || !$prepared->execute()) {
                return ['error' => 'Failed to execute EXPLAIN'];
            }

            return $prepared->fetchAll(PDO::FETCH_ASSOC);
        } finally {
            $this->pdo->setAttribute(PDO::ATTR_EMULATE_PREPARES, $emulated);
        }
    }
}
