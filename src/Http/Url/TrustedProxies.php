<?php

declare(strict_types=1);

namespace MiniPaviService\Http\Url;

use MiniPaviService\InvalidValueException;

/**
 * The reverse proxies RequestOrigin takes X-Forwarded-Proto from (TRUSTED_PROXIES), by their IP
 * addresses or ranges. Immutable.
 *
 * @internal
 */
final readonly class TrustedProxies
{
    /** @var list<IpRange> */
    private array $ranges;

    /**
     * @param string $trustedProxies IP addresses or ranges (10.0.0.0/8), separated by commas
     *
     * @throws InvalidValueException for one that isn't an IP address or range
     */
    public function __construct(string $trustedProxies)
    {
        $ranges = [];
        foreach (explode(',', $trustedProxies) as $proxy) {
            $proxy = trim($proxy);
            if ($proxy === '') {
                continue;
            }
            $ranges[] = IpRange::tryFrom($proxy) ?? throw new InvalidValueException(
                "TRUSTED_PROXIES: \"{$proxy}\" is not an IP address or range",
            );
        }
        $this->ranges = $ranges;
    }

    /**
     * Whether ip, the address a request comes from, is one of a trusted proxy
     */
    public function trust(string $ip): bool
    {
        foreach ($this->ranges as $range) {
            if ($range->contains($ip)) {
                return true;
            }
        }

        return false;
    }
}
