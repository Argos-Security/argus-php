<?php

namespace Jidar\Client;

class IpUtils
{
    public static function isIpInCidr(string $ip, string $cidr): bool
    {
        if (strpos($cidr, '/') === false) {
            return $ip === $cidr;
        }

        list($subnet, $bits) = explode('/', $cidr);
        
        // IPv4
        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
            $ipLong = ip2long($ip);
            $subnetLong = ip2long($subnet);
            $mask = -1 << (32 - (int)$bits);
            $subnetLong &= $mask;
            return ($ipLong & $mask) == $subnetLong;
        }
        
        // IPv6 (simplified but works for basic matching)
        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6)) {
            $ipBin = inet_pton($ip);
            $subnetBin = inet_pton($subnet);
            if ($ipBin === false || $subnetBin === false) {
                return false;
            }
            
            $bits = (int)$bits;
            $bytes = floor($bits / 8);
            $leftoverBits = $bits % 8;
            
            for ($i = 0; $i < $bytes; $i++) {
                if ($ipBin[$i] !== $subnetBin[$i]) {
                    return false;
                }
            }
            
            if ($leftoverBits > 0) {
                $mask = 0xFF << (8 - $leftoverBits);
                if ((ord($ipBin[$bytes]) & $mask) !== (ord($subnetBin[$bytes]) & $mask)) {
                    return false;
                }
            }
            
            return true;
        }
        
        return false;
    }

    public static function extractClientIp(
        ?string $directIp,
        ?string $xForwardedFor,
        ?string $xRealIp,
        array $trustedProxies
    ): string {
        $directIp = $directIp ?: 'unknown';

        if (empty($trustedProxies)) {
            return $directIp;
        }

        $isTrusted = false;
        foreach ($trustedProxies as $cidr) {
            if (self::isIpInCidr($directIp, $cidr)) {
                $isTrusted = true;
                break;
            }
        }

        if (!$isTrusted) {
            return $directIp;
        }

        if (!empty($xForwardedFor)) {
            $parts = array_filter(array_map('trim', explode(',', $xForwardedFor)));
            foreach ($parts as $part) {
                if (empty($part)) continue;
                
                $partTrusted = false;
                foreach ($trustedProxies as $cidr) {
                    if (self::isIpInCidr($part, $cidr)) {
                        $partTrusted = true;
                        break;
                    }
                }
                
                if (!$partTrusted && filter_var($part, FILTER_VALIDATE_IP)) {
                    return $part;
                }
            }
        }

        if (!empty($xRealIp) && filter_var($xRealIp, FILTER_VALIDATE_IP)) {
            return trim($xRealIp);
        }

        return $directIp;
    }
}
