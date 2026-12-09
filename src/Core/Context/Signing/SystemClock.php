<?php

declare(strict_types=1);

namespace MiniPaviService\Core\Context\Signing;

use Psr\Clock\ClockInterface;

/**
 * The system's clock (PSR-20), which HmacContextSigner reads the time from: the one
 * KernelBuilder gives it
 */
final readonly class SystemClock implements ClockInterface
{
    public function now(): \DateTimeImmutable
    {
        return new \DateTimeImmutable();
    }
}
