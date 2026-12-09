<?php

declare(strict_types=1);

namespace MiniPaviService\Tests\Support\Context;

use Psr\Clock\ClockInterface;

/**
 * A clock at a given time, in seconds since the Unix epoch, and later() ones
 */
final readonly class FixedClock implements ClockInterface
{
    public function __construct(
        private int $timestamp = 1_800_000_000,
    ) {}

    /**
     * The clock seconds later
     */
    public function later(int $seconds): self
    {
        return new self($this->timestamp + $seconds);
    }

    public function now(): \DateTimeImmutable
    {
        return new \DateTimeImmutable('@' . $this->timestamp);
    }
}
