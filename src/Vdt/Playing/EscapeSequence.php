<?php

declare(strict_types=1);

namespace MiniPaviService\Vdt\Playing;

/**
 * How long an escape sequence of Videotex content is (ESC and the bytes it takes), as Parser
 * cuts them
 *
 * @internal
 */
final readonly class EscapeSequence
{
    private function __construct() {}

    /**
     * Length of the escape sequence starting at position start (ESC included): past the end
     * of the content when it is cut by it
     */
    public static function lengthAt(string $vdt, int $start): int
    {
        $next = ord($vdt[$start + 1] ?? "\0");
        return match (true) {
            $next === 0x39 => 3, // PRO1 x
            // PRO2 x y, or ESC # SP x: whole screen or row attributes
            $next === 0x3A, $next === 0x23 => 4,
            $next === 0x3B => 5, // PRO3 x y z
            $next >= 0x28 && $next <= 0x2B => ($vdt[$start + 2] ?? '') === ' ' ? 4 : 3, // charset designation
            $next === 0x5B => self::csiLength($vdt, $start), // CSI ... final byte
            default => 2,
        };
    }

    private static function csiLength(string $vdt, int $start): int
    {
        $i = $start + 2;
        while ($i < \strlen($vdt) && ord($vdt[$i]) >= 0x30 && ord($vdt[$i]) <= 0x3F) {
            $i++;
        }
        return $i - $start + 1;
    }
}
