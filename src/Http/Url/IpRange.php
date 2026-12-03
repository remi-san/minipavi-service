<?php

declare(strict_types=1);

namespace MiniPaviService\Http\Url;

/**
 * A range of IP addresses (v4 or v6): an address, and how many of its first bits an address
 * in the range has the same (all of them for a single address). Immutable.
 *
 * @internal
 */
final readonly class IpRange
{
    /**
     * @param string $address packed (inet_pton())
     * @param int $prefix the number of first bits an address in the range shares with it
     */
    private function __construct(
        private string $address,
        private int $prefix,
    ) {}

    /**
     * The range written as an IP address, or an address and a prefix length (10.0.0.0/8);
     * null for anything else
     */
    public static function tryFrom(string $range): ?self
    {
        $parts = explode('/', $range, limit: 2);
        $prefix = $parts[1] ?? null;
        $address = self::packed($parts[0]);
        if ($address === null) {
            return null;
        }
        $bits = \strlen($address) * 8;
        // A number of bits, compared as a number
        if ($prefix !== null && (!ctype_digit($prefix) || $prefix > $bits)) {
            return null;
        }

        return new self($address, $prefix === null ? $bits : (int) $prefix);
    }

    /**
     * Whether ip is an IP address in the range, of the same family: its first prefix bits are
     * the range's
     */
    public function contains(string $ip): bool
    {
        $remote = self::packed($ip);
        if ($remote === null || \strlen($remote) !== \strlen($this->address)) {
            return false;
        }
        $bytes = intdiv($this->prefix, num2: 8);
        if (substr($remote, offset: 0, length: $bytes) !== substr($this->address, offset: 0, length: $bytes)) {
            return false;
        }
        $bits = $this->prefix % 8;
        if ($bits === 0) {
            return true;
        }
        // The first bits of the next byte: what is left once the others are shifted out
        $shift = 8 - $bits;

        return (\ord($remote[$bytes]) >> $shift) === (\ord($this->address[$bytes]) >> $shift);
    }

    // Packed IP address (inet_pton()), null for what isn't one. Checked first, as inet_pton()
    // follows the system's: macOS's takes leading zeros (010.0.0.1) and zone indexes (fe80::1%en0)
    private static function packed(string $ip): ?string
    {
        if (filter_var($ip, FILTER_VALIDATE_IP) === false) {
            return null;
        }
        $address = inet_pton($ip);

        return $address === false ? null : $address;
    }
}
