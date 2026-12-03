<?php

namespace Argos\Tests\Domain;

use Argos\Domain\Models\BlockStatus;
use Argos\Domain\Models\Decision;
use Argos\Domain\Models\Event;
use Argos\Domain\Models\Verdict;
use PHPUnit\Framework\TestCase;

class ModelsTest extends TestCase
{
    public function testDecisionHelpers(): void
    {
        $this->assertTrue(Decision::fromArray(['verdict' => 'ALLOW'])->isAllowed());
        $this->assertTrue(Decision::fromArray(['verdict' => 'block'])->isBlocked());
        $this->assertTrue(Decision::fromArray([])->isPending() === false); // defaults to allow
        $this->assertTrue(Decision::fromArray(['verdict' => 'pending'])->isPending());
    }

    public function testDecisionMapsEventAndSessionIds(): void
    {
        $d = Decision::fromArray(['verdict' => 'BLOCK', 'reason' => 'ml', 'event_id' => 'e1', 'session_id' => 's1']);
        $this->assertSame('block', $d->verdict);
        $this->assertSame('ml', $d->reason);
        $this->assertSame('e1', $d->eventId);
        $this->assertSame('s1', $d->sessionId);
    }

    public function testEventMapsAliasesAndVerdict(): void
    {
        $e = Event::fromArray([
            'event_id' => 'e1',
            'session_id' => 's1',
            'environment_id' => 'env',
            'verdict' => 'BLOCK',
            'anomaly_score' => 0.9,
            'payload' => ['event_type' => 'login'],
        ]);
        $this->assertSame('e1', $e->id);
        $this->assertTrue($e->isBlocked());
        $this->assertSame(0.9, $e->anomalyScore);
        $this->assertSame('login', $e->payload['event_type']);
    }

    public function testEventFallsBackToIdAndIsNotBlocked(): void
    {
        $e = Event::fromArray(['id' => 'x', 'decision' => ['verdict' => 'BLOCK']]);
        $this->assertSame('x', $e->id);
        $this->assertFalse($e->isBlocked()); // signal is only verdict/signal
        $this->assertNull($e->anomalyScore);
    }

    public function testEventToArray(): void
    {
        $e = Event::fromArray(['event_id' => 'e1', 'signal' => 'ALLOW']);
        $this->assertSame('e1', $e->toArray()['id']);
        $this->assertSame('ALLOW', $e->toArray()['signal']);
    }

    public function testVerdictNormalisation(): void
    {
        $this->assertSame('BLOCK', Verdict::normalize(['verdict' => 'block']));
        $this->assertSame('ALLOW', Verdict::normalize(['decision' => ['verdict' => 'allow']]));
        $this->assertSame('', Verdict::normalize(null));
        $this->assertTrue(Verdict::isBlock('block'));
        $this->assertFalse(Verdict::isBlock('allow'));
    }

    public function testBlockStatusSerialisation(): void
    {
        $s = new BlockStatus(ipBlocked: true, ipReason: 'r', blocked: true, blockReason: 'r');
        $this->assertSame([
            'ip_blocked' => true,
            'ip_reason' => 'r',
            'user_blocked' => false,
            'user_reason' => '',
            'blocked' => true,
            'block_reason' => 'r',
        ], $s->toArray());
    }
}
