<?php

declare(strict_types=1);

namespace MethorZ\Profiler\Database;

use PDO;
use PDOException;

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
     * @return array<string, mixed>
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
            return ['error' => $e->getMessage()];
        }
    }

    public function needsOptimization(array $explainData): bool
    {
        if (isset($explainData['error'])) {
            return false;
        }

        foreach ($explainData as $row) {
            // Check for common issues
            if (isset($row['type']) && $row['type'] === 'ALL') {
                return true; // Full table scan
            }

            if (isset($row['Extra']) && str_contains($row['Extra'], 'Using filesort')) {
                return true; // Filesort detected
            }

            if (isset($row['Extra']) && str_contains($row['Extra'], 'Using temporary')) {
                return true; // Temporary table detected
            }

            if (isset($row['rows']) && $row['rows'] > 10000) {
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

        foreach ($explainData as $row) {
            $table = $row['table'] ?? 'unknown';

            if (isset($row['type']) && $row['type'] === 'ALL') {
                $suggestions[] = sprintf(
                    'Full table scan on "%s" - consider adding an index',
                    $table,
                );
            }

            if (isset($row['key']) && $row['key'] === null && isset($row['possible_keys'])) {
                $suggestions[] = sprintf(
                    'No index used on "%s" despite possible keys: %s',
                    $table,
                    $row['possible_keys'],
                );
            }

            if (isset($row['Extra']) && str_contains($row['Extra'], 'Using filesort')) {
                $suggestions[] = sprintf(
                    'Filesort on "%s" - consider adding an index that matches ORDER BY',
                    $table,
                );
            }

            if (isset($row['Extra']) && str_contains($row['Extra'], 'Using temporary')) {
                $suggestions[] = sprintf(
                    'Temporary table on "%s" - may need query optimization',
                    $table,
                );
            }

            if (isset($row['rows']) && $row['rows'] > 10000) {
                $suggestions[] = sprintf(
                    'High row count on "%s": %d rows examined - consider narrowing query scope',
                    $table,
                    $row['rows'],
                );
            }
        }

        return array_unique($suggestions);
    }

    /**
     * @return array<string, mixed>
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
