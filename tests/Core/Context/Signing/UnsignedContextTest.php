<?php

declare(strict_types=1);

namespace MiniPaviService\Tests\Core\Context\Signing;

use MiniPaviService\Core\Context\Signing\UnsignedContext;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(UnsignedContext::class)]
final class UnsignedContextTest extends TestCase
{
    public function testLeavesTheContextAsItIs(): void
    {
        $signer = new UnsignedContext();

        self::assertSame('{"route":"menu"}', $signer->sign('{"route":"menu"}'));
        self::assertSame('{"route":"menu"}', $signer->verify('{"route":"menu"}'));
    }
}
