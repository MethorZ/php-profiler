<?php

declare(strict_types=1);

namespace MethorZ\Profiler\Tests\Unit\Database;

use MethorZ\Profiler\Database\MysqlQueryExplainer;
use PDO;
use PDOException;
use PDOStatement;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class MysqlQueryExplainerTest extends TestCase
{
    public function testExplainUsesNativePrepareAndRestoresEmulation(): void
    {
        $rows = [['table' => 'users', 'type' => 'ALL']];
        $statement = $this->createStub(PDOStatement::class);
        $statement->method('execute')->willReturn(true);
        $statement->method('fetchAll')->willReturn($rows);

        /** @var list<string> $calls */
        $calls = [];
        $pdo = $this->createMock(PDO::class);
        $pdo->expects($this->never())->method('query');
        $pdo->method('getAttribute')->willReturn(true);
        $pdo->method('setAttribute')->willReturnCallback(
            static function (int $attribute, mixed $value) use (&$calls): bool {
                $calls[] = $attribute . ':' . var_export($value, true);

                return true;
            },
        );
        $pdo->expects($this->once())->method('prepare')->willReturnCallback(
            static function (string $sql) use (&$calls, $statement): PDOStatement {
                $calls[] = $sql;

                return $statement;
            },
        );

        $result = (new MysqlQueryExplainer($pdo))->explain('SELECT * FROM users');

        $this->assertSame($rows, $result);
        $this->assertSame(
            [
                PDO::ATTR_EMULATE_PREPARES . ':false',
                'EXPLAIN SELECT * FROM users',
                PDO::ATTR_EMULATE_PREPARES . ':true',
            ],
            $calls,
        );
    }

    #[DataProvider('multipleStatements')]
    public function testRefusesMultipleStatements(string $query): void
    {
        $result = (new MysqlQueryExplainer($this->untouchedPdo()))->explain($query);

        $this->assertSame(['error' => 'EXPLAIN refused: multiple statements are not allowed'], $result);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function multipleStatements(): array
    {
        return [
            'interpolated injection' => ["SELECT * FROM users WHERE name = ''; DROP TABLE users; --'"],
            'two selects' => ['SELECT 1; SELECT 2'],
            'two selects with trailing semicolon' => ['SELECT 1; SELECT 2;'],
        ];
    }

    #[DataProvider('analyzeStatements')]
    public function testRefusesAnalyze(string $query): void
    {
        $result = (new MysqlQueryExplainer($this->untouchedPdo()))->explain($query);

        $this->assertSame(['error' => 'EXPLAIN refused: ANALYZE executes the statement'], $result);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function analyzeStatements(): array
    {
        return [
            'leading keyword' => ['ANALYZE SELECT * FROM users'],
            'lower case with format' => ['analyze format=tree select 1'],
            'after block comment' => ['/* app */ ANALYZE SELECT 1'],
            'after line comment' => ["-- app\nANALYZE SELECT 1"],
            'executable comment' => ['/*! ANALYZE */ SELECT 1'],
            'versioned comment without space' => ['/*!80018ANALYZE*/ SELECT 1'],
        ];
    }

    #[DataProvider('singleStatements')]
    public function testAcceptsSingleStatement(string $query, string $expectedSql): void
    {
        $statement = $this->createStub(PDOStatement::class);
        $statement->method('execute')->willReturn(true);
        $statement->method('fetchAll')->willReturn([]);

        $pdo = $this->createMock(PDO::class);
        $pdo->method('setAttribute')->willReturn(true);
        $pdo->expects($this->once())->method('prepare')->with($expectedSql)->willReturn($statement);

        $this->assertSame([], (new MysqlQueryExplainer($pdo))->explain($query));
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function singleStatements(): array
    {
        return [
            'trailing semicolon' => ["SELECT 1;\n", 'EXPLAIN SELECT 1'],
            'identifier containing analyze' => [
                'SELECT analyzed_at FROM analyzer',
                'EXPLAIN SELECT analyzed_at FROM analyzer',
            ],
        ];
    }

    public function testRefusesWhenNativePrepareCannotBeEnabled(): void
    {
        $pdo = $this->createMock(PDO::class);
        $pdo->method('setAttribute')->willReturn(false);
        $pdo->expects($this->never())->method('prepare');
        $pdo->expects($this->never())->method('query');

        $result = (new MysqlQueryExplainer($pdo))->explain('SELECT 1');

        $this->assertSame(['error' => 'EXPLAIN refused: native prepared statements are not available'], $result);
    }

    public function testReportsPrepareFailureAndRestoresEmulation(): void
    {
        /** @var list<array{int, mixed}> $changes */
        $changes = [];
        $pdo = $this->createStub(PDO::class);
        $pdo->method('getAttribute')->willReturn(true);
        $pdo->method('setAttribute')->willReturnCallback(
            static function (int $attribute, mixed $value) use (&$changes): bool {
                $changes[] = [$attribute, $value];

                return true;
            },
        );
        $pdo->method('prepare')->willThrowException(new PDOException('syntax error'));

        $result = (new MysqlQueryExplainer($pdo))->explain('SELECT');

        $this->assertSame(['error' => 'EXPLAIN failed'], $result);
        $this->assertSame(
            [[PDO::ATTR_EMULATE_PREPARES, false], [PDO::ATTR_EMULATE_PREPARES, true]],
            $changes,
        );
    }

    public function testDoesNotLeakServerMessage(): void
    {
        $pdo = $this->createStub(PDO::class);
        $pdo->method('getAttribute')->willReturn(true);
        $pdo->method('setAttribute')->willReturn(true);
        $pdo->method('prepare')->willThrowException(
            new PDOException("SQLSTATE[42S02]: Table 'shop.secret_users' doesn't exist (host 10.0.0.5)"),
        );

        $result = (new MysqlQueryExplainer($pdo))->explain('SELECT * FROM secret_users');

        $this->assertSame(['error' => 'EXPLAIN failed'], $result);
    }

    public function testReportsSqlStateOfFailure(): void
    {
        $exception = new PDOException('Table \'shop.secret_users\' doesn\'t exist');
        $exception->errorInfo = ['42S02', 1146, 'Table \'shop.secret_users\' doesn\'t exist'];
        $pdo = $this->createStub(PDO::class);
        $pdo->method('getAttribute')->willReturn(true);
        $pdo->method('setAttribute')->willReturn(true);
        $pdo->method('prepare')->willThrowException($exception);

        $result = (new MysqlQueryExplainer($pdo))->explain('SELECT * FROM secret_users');

        $this->assertSame(['error' => 'EXPLAIN failed (SQLSTATE 42S02)'], $result);
    }

    private function untouchedPdo(): PDO
    {
        $pdo = $this->createMock(PDO::class);
        $pdo->expects($this->never())->method('prepare');
        $pdo->expects($this->never())->method('query');

        return $pdo;
    }

    public function testNeedsOptimizationDetectsFullScanFilesortTemporaryAndManyRows(): void
    {
        $explainer = new MysqlQueryExplainer($this->untouchedPdo());

        $this->assertTrue($explainer->needsOptimization([['type' => 'ALL']]));
        $this->assertTrue($explainer->needsOptimization([['type' => 'ref', 'Extra' => 'Using filesort']]));
        $this->assertTrue($explainer->needsOptimization([['type' => 'ref', 'Extra' => 'Using temporary']]));
        $this->assertTrue($explainer->needsOptimization([['type' => 'ref', 'rows' => '10001']]));
        $this->assertFalse($explainer->needsOptimization([['type' => 'ref', 'Extra' => 'Using index', 'rows' => 3]]));
        $this->assertFalse($explainer->needsOptimization(['error' => 'EXPLAIN failed']));
    }

    public function testSuggestionsReportUnusedIndexWhenKeyIsNull(): void
    {
        $explainer = new MysqlQueryExplainer($this->untouchedPdo());

        $suggestions = $explainer->getSuggestions([
            ['table' => 'users', 'type' => 'ALL', 'key' => null, 'possible_keys' => 'idx_a,idx_b'],
            ['table' => 'orders', 'type' => 'ALL', 'key' => null, 'possible_keys' => null],
        ]);

        $this->assertSame(
            [
                'Full table scan on "users" - consider adding an index',
                'No index used on "users" despite possible keys: idx_a,idx_b',
                'Full table scan on "orders" - consider adding an index',
            ],
            array_values($suggestions),
        );
    }

    public function testSuggestionsReportFilesortTemporaryTableAndRowCount(): void
    {
        $explainer = new MysqlQueryExplainer($this->untouchedPdo());

        $suggestions = $explainer->getSuggestions([
            ['table' => 'users', 'type' => 'ref', 'key' => 'idx', 'Extra' => 'Using temporary; Using filesort', 'rows' => 25000],
        ]);

        $this->assertSame(
            [
                'Filesort on "users" - consider adding an index that matches ORDER BY',
                'Temporary table on "users" - may need query optimization',
                'High row count on "users": 25000 rows examined - consider narrowing query scope',
            ],
            array_values($suggestions),
        );
        $this->assertSame([], $explainer->getSuggestions(['error' => 'EXPLAIN failed']));
    }
}
