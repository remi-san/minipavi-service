<?php

declare(strict_types=1);

namespace MiniPaviService\Tests\Gateway;

use MiniPaviService\Gateway\GatewayRequest;
use MiniPaviService\Minitel\ConnectionCode;
use MiniPaviService\Minitel\FunctionKey;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(GatewayRequest::class)]
final class GatewayRequestTest extends TestCase
{
    public function testKeyOfWhatTheGatewaySends(): void
    {
        self::assertSame(FunctionKey::Send, GatewayRequest::keyOf('ENVOI'));
        self::assertSame(ConnectionCode::Connect, GatewayRequest::keyOf('CNX'));
        self::assertSame(ConnectionCode::BackgroundCall, GatewayRequest::keyOf('BGCALL-WM-1'));
        self::assertNull(GatewayRequest::keyOf('UNKNOWN'));
        self::assertNull(GatewayRequest::keyOf(''));
    }

    public function testFctnIsTheNameOfTheKeyAsTheGatewaySendsIt(): void
    {
        self::assertSame('ENVOI', (new GatewayRequest(FunctionKey::Send))->fctn());
        self::assertSame('CNX', (new GatewayRequest(ConnectionCode::Connect))->fctn());
        self::assertSame('', (new GatewayRequest(null))->fctn());
    }
}
