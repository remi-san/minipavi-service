<?php

declare(strict_types=1);

namespace MiniPaviService\Tests\Core\Context\Signing;

use MiniPaviService\Core\Context\Signing\SystemClock;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(SystemClock::class)]
final class SystemClockTest extends TestCase
{
    public function testGivesTheSystemsTime(): void
    {
        $before = new \DateTimeImmutable();

        $now = (new SystemClock())->now();

        self::assertGreaterThanOrEqual($before, $now);
        self::assertLessThanOrEqual(new \DateTimeImmutable(), $now);
    }
}
