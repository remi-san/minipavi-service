<?php

declare(strict_types=1);

namespace MiniPaviService\Tests\Gateway;

use MiniPaviService\Gateway\GatewayResponse;
use MiniPaviService\InvalidValueException;
use MiniPaviService\Vdt\Vdt;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(GatewayResponse::class)]
final class GatewayResponseTest extends TestCase
{
    public function testTheContextCanBeAsLongAsTheGatewayGivesBack(): void
    {
        $context = str_repeat('a', times: 64_000);

        self::assertSame($context, (new GatewayResponse(new Vdt(), $context))->context);
    }

    public function testTheContextIsCountedInCharactersAsTheGatewayCountsIt(): void
    {
        // 64,000 characters, 128,000 bytes: given back whole
        $context = str_repeat('é', times: 64_000);

        self::assertSame($context, (new GatewayResponse(new Vdt(), $context))->context);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function contextsKept(): iterable
    {
        yield 'a context' => ['{"route":"next"}', '{"route":"next"}'];
        // Any character is a context: the gateway checks the length only
        yield 'a zero' => ['0', '0'];
        yield 'none: the one kept before' => ['', '{"route":"before"}'];
    }

    #[DataProvider('contextsKept')]
    public function testTheGatewayKeepsTheContextOfAResponseWithOne(string $context, string $kept): void
    {
        self::assertSame($kept, (new GatewayResponse(new Vdt(), $context))->contextKept('{"route":"before"}'));
    }

    public function testAContextLongerThanTheGatewayGivesBackIsRejected(): void
    {
        // The gateway would cut it, and the next request's context couldn't be read
        $this->expectException(InvalidValueException::class);
        $this->expectExceptionMessage(
            'The context is 64001 characters long, more than the 64000 the gateway gives back: keep less in the controllers\' parameters',
        );

        new GatewayResponse(new Vdt(), str_repeat('é', times: 64_001));
    }
}
