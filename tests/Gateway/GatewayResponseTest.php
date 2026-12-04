<?php

declare(strict_types=1);

namespace MiniPaviService\Tests\Gateway;

use MiniPaviService\Gateway\GatewayResponse;
use MiniPaviService\InvalidValueException;
use MiniPaviService\Vdt\Vdt;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(GatewayResponse::class)]
final class GatewayResponseTest extends TestCase
{
    public function testTheContextCanBeAsLongAsTheGatewayGivesBack(): void
    {
        $context = str_repeat('a', times: 65_000);

        self::assertSame($context, (new GatewayResponse(new Vdt(), $context))->context);
    }

    public function testTheContextIsCountedInCharactersAsTheGatewayCountsIt(): void
    {
        // 65,000 characters, 130,000 bytes: given back whole
        $context = str_repeat('é', times: 65_000);

        self::assertSame($context, (new GatewayResponse(new Vdt(), $context))->context);
    }

    public function testAContextLongerThanTheGatewayGivesBackIsRejected(): void
    {
        // The gateway would cut it, and the next request's context couldn't be read
        $this->expectException(InvalidValueException::class);
        $this->expectExceptionMessage(
            'The context is 65001 characters long, more than the 65000 the gateway gives back: keep less in the controllers\' parameters',
        );

        new GatewayResponse(new Vdt(), str_repeat('é', times: 65_001));
    }
}
