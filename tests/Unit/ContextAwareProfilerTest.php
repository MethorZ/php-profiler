<?php

declare(strict_types=1);

namespace MethorZ\Profiler\Tests\Unit;

use MethorZ\Profiler\ContextAwareProfiler;
use MethorZ\Profiler\OperationProfiler;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ContextAwareProfilerTest extends TestCase
{
    protected function setUp(): void
    {
        // Clear environment variable
        putenv('APP_ENV');
    }

    protected function tearDown(): void
    {
        putenv('APP_ENV');
        OperationProfiler::setEnabled(true);
    }

    public function testCreate(): void
    {
        $profiler = ContextAwareProfiler::create();

        $this->assertInstanceOf(ContextAwareProfiler::class, $profiler);
    }

    public function testForceEnable(): void
    {
        $profiler = ContextAwareProfiler::create()->forceEnable();
        $config = $profiler->getConfiguration();

        $this->assertTrue($config['enabled']);
        $this->assertEquals('Forced enabled', $config['reason']);
    }

    public function testForceSamplingRate(): void
    {
        $profiler = ContextAwareProfiler::create()
            ->forceEnable()
            ->forceSamplingRate(0.3);

        $config = $profiler->getConfiguration();

        $this->assertEquals(0.3, $config['sampling_rate']);
    }

    public function testConfigurationForDevelopment(): void
    {
        putenv('APP_ENV=development');

        $profiler = ContextAwareProfiler::create();
        $config = $profiler->getConfiguration();

        $this->assertTrue($config['enabled']);
        $this->assertEquals(1.0, $config['sampling_rate']);
        $this->assertStringContainsString('Development', $config['reason']);
    }

    public function testConfigurationForTesting(): void
    {
        putenv('APP_ENV=testing');

        $profiler = ContextAwareProfiler::create();
        $config = $profiler->getConfiguration();

        $this->assertTrue($config['enabled']);
        $this->assertEquals(1.0, $config['sampling_rate']);
        $this->assertStringContainsString('Testing', $config['reason']);
    }

    public function testIsProduction(): void
    {
        putenv('APP_ENV=production');

        $profiler = ContextAwareProfiler::create();

        $this->assertTrue($profiler->isProduction());
    }

    public function testIsCLI(): void
    {
        $profiler = ContextAwareProfiler::create();

        // We're running tests in CLI
        $this->assertTrue($profiler->isCLI());
    }

    public function testStartReturnsProfiler(): void
    {
        $profiler = ContextAwareProfiler::create()->forceEnable();

        $opProfiler = $profiler->start('test_operation');

        $this->assertInstanceOf(OperationProfiler::class, $opProfiler);
    }

    #[DataProvider('productionNames')]
    public function testProductionAliasesAndUnknownNamesUseProductionPolicy(string $name): void
    {
        putenv('APP_ENV=' . $name);

        $profiler = ContextAwareProfiler::create();
        $config = $profiler->getConfiguration();

        $this->assertTrue($profiler->isProduction());
        $this->assertTrue($config['enabled']);
        $this->assertSame(0.1, $config['sampling_rate']);
        $this->assertStringContainsString('Production', $config['reason']);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function productionNames(): array
    {
        return [
            'production' => ['production'],
            'prod' => ['prod'],
            'live' => ['live'],
            'staging' => ['staging'],
            'upper case' => ['PRODUCTION'],
            'unknown' => ['qa-cluster-7'],
        ];
    }

    #[DataProvider('developmentNames')]
    public function testDevelopmentAliases(string $name): void
    {
        putenv('APP_ENV=' . $name);

        $profiler = ContextAwareProfiler::create();
        $config = $profiler->getConfiguration();

        $this->assertFalse($profiler->isProduction());
        $this->assertSame(1.0, $config['sampling_rate']);
        $this->assertStringContainsString('Development', $config['reason']);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function developmentNames(): array
    {
        return [
            'development' => ['development'],
            'dev' => ['dev'],
            'local' => ['local'],
            'padded and upper case' => [' Dev '],
        ];
    }

    #[DataProvider('aliasesOfTesting')]
    public function testTestingAliases(string $name): void
    {
        putenv('APP_ENV=' . $name);

        $config = ContextAwareProfiler::create()->getConfiguration();

        $this->assertSame(1.0, $config['sampling_rate']);
        $this->assertStringContainsString('Testing', $config['reason']);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function aliasesOfTesting(): array
    {
        return [
            'testing' => ['testing'],
            'test' => ['test'],
        ];
    }

    public function testUnsetEnvironmentUsesProductionPolicy(): void
    {
        $config = ContextAwareProfiler::create()->getConfiguration();

        $this->assertSame(0.1, $config['sampling_rate']);
        $this->assertStringContainsString('Production', $config['reason']);
    }

    public function testStartDoesNotChangeGlobalEnabledFlag(): void
    {
        putenv('APP_ENV=development');

        ContextAwareProfiler::create()->start('test_operation');

        $this->assertTrue(OperationProfiler::isEnabled());
    }

    public function testStartKeepsGloballyDisabledProfilingDisabled(): void
    {
        putenv('APP_ENV=development');
        OperationProfiler::setEnabled(false);

        $opProfiler = ContextAwareProfiler::create()->start('test_operation');

        $this->assertFalse(OperationProfiler::isEnabled());
        $this->assertSame([], $opProfiler->end());
    }
}
