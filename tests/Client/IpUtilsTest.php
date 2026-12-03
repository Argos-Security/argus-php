<?php

namespace Argos\Tests\Client;

use Argos\Client\IpUtils;
use PHPUnit\Framework\TestCase;

class IpUtilsTest extends TestCase
{
    public function testExactIpMatch(): void
    {
        $this->assertTrue(IpUtils::isIpInCidr('203.0.113.1', '203.0.113.1'));
        $this->assertFalse(IpUtils::isIpInCidr('203.0.113.2', '203.0.113.1'));
    }

    public function testIpv4Cidr(): void
    {
        $this->assertTrue(IpUtils::isIpInCidr('10.1.2.3', '10.0.0.0/8'));
        $this->assertFalse(IpUtils::isIpInCidr('11.1.2.3', '10.0.0.0/8'));
        $this->assertTrue(IpUtils::isIpInCidr('192.168.5.4', '192.168.0.0/16'));
        $this->assertFalse(IpUtils::isIpInCidr('192.169.5.4', '192.168.0.0/16'));
    }

    public function testIpv6Cidr(): void
    {
        $this->assertTrue(IpUtils::isIpInCidr('2001:db8::1', '2001:db8::/32'));
        $this->assertFalse(IpUtils::isIpInCidr('2001:db9::1', '2001:db8::/32'));
        $this->assertTrue(IpUtils::isIpInCidr('2001:db8::1', '2001:db8::1/128'));
        $this->assertFalse(IpUtils::isIpInCidr('2001:db8::2', '2001:db8::1/128'));
    }

    public function testIgnoresForwardedHeadersWithoutTrustedProxies(): void
    {
        $this->assertSame('203.0.113.9', IpUtils::extractClientIp('203.0.113.9', '1.2.3.4', '5.6.7.8', []));
    }

    public function testUsesForwardedHeaderFromTrustedProxy(): void
    {
        $this->assertSame(
            '198.51.100.7',
            IpUtils::extractClientIp('10.0.0.5', '198.51.100.7, 10.0.0.4', null, ['10.0.0.0/8'])
        );
    }

    public function testFallsBackToRealIpAndThenDirect(): void
    {
        $this->assertSame(
            '198.51.100.8',
            IpUtils::extractClientIp('10.0.0.5', null, '198.51.100.8', ['10.0.0.0/8'])
        );
        $this->assertSame(
            '10.0.0.5',
            IpUtils::extractClientIp('10.0.0.5', 'not-an-ip', 'also-bad', ['10.0.0.0/8'])
        );
        $this->assertSame('unknown', IpUtils::extractClientIp(null, null, null, []));
    }
}
