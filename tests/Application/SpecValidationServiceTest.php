<?php

namespace Argos\Tests\Application;

use Argos\Application\Services\SpecValidationService;
use Argos\Tests\Support\FakeClock;
use Argos\Tests\Support\FakeSpecSource;
use Argos\Tests\Support\RecordingDiagnostics;
use PHPUnit\Framework\TestCase;

class SpecValidationServiceTest extends TestCase
{
    private const SPEC = '{"paths":{"/api/todos":{"post":{"requestBody":{"content":{"application/json":{"schema":{"type":"object"}}}}}},"/api/todos/{id}":{"get":{}}}}';

    public function testLoadsEagerlyAndExposesMetadata(): void
    {
        $clock = new FakeClock();
        $diag = new RecordingDiagnostics();
        $service = new SpecValidationService(new FakeSpecSource(self::SPEC), 3600, $clock, $diag);

        $this->assertFalse($service->isLoaded());
        $service->initialize();
        $this->assertTrue($service->isLoaded());
        $this->assertSame(2, $service->pathCount());
        $this->assertSame($clock->now(), $service->lastFetch());
        $this->assertStringContainsString('2 paths', implode(' ', $diag->info));
    }

    public function testValidatesAgainstLoadedSpec(): void
    {
        $service = new SpecValidationService(new FakeSpecSource(self::SPEC), 3600, new FakeClock(), new RecordingDiagnostics());
        $service->initialize();
        $result = $service->validate('POST', '/api/todos', [], [], '{"text":"x"}');
        $this->assertNotNull($result);
        $this->assertTrue($result['valid']);
    }

    public function testReturnsNullWhenSpecUnavailable(): void
    {
        $service = new SpecValidationService(new FakeSpecSource(null), 3600, new FakeClock(), new RecordingDiagnostics());
        $service->initialize();
        $this->assertFalse($service->isLoaded());
        $this->assertNull($service->validate('GET', '/x'));
    }

    public function testSwallowsSourceErrors(): void
    {
        $source = new FakeSpecSource(self::SPEC, true);
        $service = new SpecValidationService($source, 3600, new FakeClock(), new RecordingDiagnostics());
        $service->initialize();
        $this->assertFalse($service->isLoaded());
        $this->assertNull($service->validate('GET', '/x'));
        $this->assertSame(2, $source->calls);
    }

    public function testRefreshesAfterTtl(): void
    {
        $clock = new FakeClock();
        $source = new FakeSpecSource(self::SPEC);
        $service = new SpecValidationService($source, 10, $clock, new RecordingDiagnostics());
        $service->initialize();
        $this->assertSame(1, $source->calls);

        $clock->advance(9.9);
        $service->validate('GET', '/api/todos/1');
        $this->assertSame(1, $source->calls);

        $clock->advance(0.2);
        $service->validate('GET', '/api/todos/1');
        $this->assertSame(2, $source->calls);
    }

    public function testFailedRefreshBacksOffFiveMinutes(): void
    {
        $clock = new FakeClock();
        $source = new FakeSpecSource(self::SPEC);
        $service = new SpecValidationService($source, 10, $clock, new RecordingDiagnostics());
        $service->initialize();
        $this->assertSame(1, $source->calls);

        $source->setFail(true);
        $clock->advance(11);
        $service->validate('GET', '/api/todos/1');
        $service->validate('GET', '/api/todos/1');

        // Second call must not immediately retry the failing source.
        $this->assertSame(2, $source->calls);
    }
}
