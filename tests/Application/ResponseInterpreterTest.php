<?php

namespace Argos\Tests\Application;

use Argos\Application\Services\ResponseInterpreter;
use Argos\Domain\Errors\ArgosAuthenticationError;
use Argos\Domain\Errors\ArgosError;
use Argos\Domain\Errors\ArgosRateLimitError;
use Argos\Ports\Outbound\TransportResponse;
use PHPUnit\Framework\TestCase;

class ResponseInterpreterTest extends TestCase
{
    public function testParsesSuccessfulJson(): void
    {
        $this->assertSame(['ok' => true], ResponseInterpreter::interpret(new TransportResponse(200, '{"ok":true}')));
    }

    public function testReturnsEmptyArrayForEmptyOrInvalidBody(): void
    {
        $this->assertSame([], ResponseInterpreter::interpret(new TransportResponse(200, '')));
        $this->assertSame([], ResponseInterpreter::interpret(new TransportResponse(200, 'nope')));
        $this->assertSame([], ResponseInterpreter::interpret(new TransportResponse(200, 'null')));
    }

    public function testIngest403IsDataNotError(): void
    {
        $this->assertSame(
            ['verdict' => 'BLOCK', 'anomaly_score' => 0.99],
            ResponseInterpreter::interpretIngest(new TransportResponse(403, '{"verdict":"BLOCK","anomaly_score":0.99}'))
        );
    }

    public function testMaps401ToAuthenticationError(): void
    {
        $this->expectException(ArgosAuthenticationError::class);
        ResponseInterpreter::interpret(new TransportResponse(401, '{"error":"bad key"}'));
    }

    public function testMaps403ToAuthenticationErrorForNonIngestCalls(): void
    {
        $this->expectException(ArgosAuthenticationError::class);
        ResponseInterpreter::interpret(new TransportResponse(403, '{}'));
    }

    public function testMaps429ToRateLimitWithRetryAfter(): void
    {
        try {
            ResponseInterpreter::interpret(new TransportResponse(429, '{"error":"slow"}', 12.0));
        } catch (ArgosRateLimitError $e) {
            $this->assertSame(12, $e->retryAfter);
            return;
        }
        $this->fail('expected ArgosRateLimitError');
    }

    public function testRetryAfterDefaultsToNull(): void
    {
        try {
            ResponseInterpreter::interpret(new TransportResponse(429, '{}'));
        } catch (ArgosRateLimitError $e) {
            $this->assertNull($e->retryAfter);
            return;
        }
        $this->fail('expected ArgosRateLimitError');
    }

    public function testMaps5xxAnd4xxToArgosErrorWithMessage(): void
    {
        try {
            ResponseInterpreter::interpret(new TransportResponse(503, '{"error":"down"}'));
        } catch (ArgosError $e) {
            $this->assertSame('down', $e->getMessage());
        }
        try {
            ResponseInterpreter::interpret(new TransportResponse(400, '{"error":{"message":"bad input"}}'));
        } catch (ArgosError $e) {
            $this->assertSame('bad input', $e->getMessage());
        }
    }
}
