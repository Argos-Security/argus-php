<?php

namespace Argos\Tests\Domain;

use Argos\Domain\Caching\BlocklistCache;
use Argos\Domain\Resilience\CircuitBreaker;
use Argos\Domain\Resilience\RetryCalculator;
use Argos\Domain\Resilience\RetryConfig;
use Argos\Domain\Resilience\RetryStrategy;
use Argos\Tests\Support\FakeClock;
use PHPUnit\Framework\TestCase;

class ResilienceTest extends TestCase
{
    public function testCacheHitAndMiss(): void
    {
        $cache = new BlocklistCache(60, new FakeClock());
        $this->assertNull($cache->get('ip:1.2.3.4'));
        $cache->set('ip:1.2.3.4', ['blocked' => true, 'reason' => 'abuse']);
        $this->assertSame(['blocked' => true, 'reason' => 'abuse'], $cache->get('ip:1.2.3.4'));
    }

    public function testCacheExpiresAfterTtl(): void
    {
        $clock = new FakeClock();
        $cache = new BlocklistCache(60, $clock);
        $cache->set('user:u1', ['blocked' => false, 'reason' => '']);
        $clock->advance(59.9);
        $this->assertNotNull($cache->get('user:u1'));
        $clock->advance(0.2);
        $this->assertNull($cache->get('user:u1'));
    }

    public function testCacheClear(): void
    {
        $cache = new BlocklistCache(60, new FakeClock());
        $cache->set('a', ['blocked' => true]);
        $cache->clear();
        $this->assertNull($cache->get('a'));
    }

    public function testBreakerStaysClosedBelowThreshold(): void
    {
        $breaker = new CircuitBreaker(3, 60, new FakeClock());
        $breaker->recordFailure();
        $breaker->recordFailure();
        $this->assertFalse($breaker->isOpen());
        $this->assertSame(2, $breaker->getFailureCount());
    }

    public function testBreakerOpensAtThreshold(): void
    {
        $breaker = new CircuitBreaker(2, 60, new FakeClock());
        $breaker->recordFailure();
        $breaker->recordFailure();
        $this->assertTrue($breaker->isOpen());
    }

    public function testBreakerAutoResetsAfterTimeout(): void
    {
        $clock = new FakeClock();
        $breaker = new CircuitBreaker(1, 5, $clock);
        $breaker->recordFailure();
        $this->assertTrue($breaker->isOpen());
        $clock->advance(5.1);
        $this->assertFalse($breaker->isOpen());
        $this->assertSame(0, $breaker->getFailureCount());
    }

    public function testBreakerSuccessResets(): void
    {
        $breaker = new CircuitBreaker(1, 5, new FakeClock());
        $breaker->recordFailure();
        $breaker->recordSuccess();
        $this->assertFalse($breaker->isOpen());
        $this->assertSame(0, $breaker->getFailureCount());
    }

    public function testExponentialRetry(): void
    {
        $calc = new RetryCalculator(new RetryConfig(RetryStrategy::EXPONENTIAL, 100, 1000, false));
        $this->assertSame(100, $calc->calculateDelay(1));
        $this->assertSame(200, $calc->calculateDelay(2));
        $this->assertSame(400, $calc->calculateDelay(3));
        $this->assertSame(800, $calc->calculateDelay(4));
    }

    public function testLinearRetry(): void
    {
        $calc = new RetryCalculator(new RetryConfig(RetryStrategy::LINEAR, 100, 1000, false));
        $this->assertSame(100, $calc->calculateDelay(1));
        $this->assertSame(300, $calc->calculateDelay(3));
    }

    public function testNoneRetryUsesBaseDelay(): void
    {
        $calc = new RetryCalculator(new RetryConfig(RetryStrategy::NONE, 100, 1000, false));
        $this->assertSame(100, $calc->calculateDelay(7));
    }

    public function testRetryCapsAtMaxDelay(): void
    {
        $calc = new RetryCalculator(new RetryConfig(RetryStrategy::EXPONENTIAL, 100, 1000, false));
        $this->assertSame(1000, $calc->calculateDelay(10));
    }

    public function testJitterStaysWithinRange(): void
    {
        $calc = new RetryCalculator(new RetryConfig(RetryStrategy::EXPONENTIAL, 100, 10000, true));
        for ($i = 0; $i < 50; $i++) {
            $delay = $calc->calculateDelay(2); // 200ms nominal
            $this->assertGreaterThanOrEqual(100, $delay);
            $this->assertLessThanOrEqual(200, $delay);
        }
    }
}
