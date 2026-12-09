<?php

declare(strict_types=1);

namespace MiniPaviService\Tests\Gateway\Command;

use MiniPaviService\Gateway\Command\CallMode;
use MiniPaviService\Gateway\GatewayRequest;
use MiniPaviService\Minitel\ConnectionCode;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(CallMode::class)]
final class CallModeTest extends TestCase
{
    /**
     * The key of the request the gateway calls with, as the service reads what it sends
     * (fctn): DIRECTCNX, a connection; DIRECT, no key it knows
     */
    public function testEachModeCallsWithTheKeyTheGatewaySends(): void
    {
        self::assertSame([GatewayRequest::keyOf('DIRECTCNX'), GatewayRequest::keyOf('DIRECT')], [
            CallMode::Connect->key(),
            CallMode::Direct->key(),
        ]);
        self::assertSame(ConnectionCode::DirectConnect, CallMode::Connect->key());
    }

    public function testOnlyTheContinuationOfTheSessionSendsTheContext(): void
    {
        self::assertSame(['', '{}'], [CallMode::Connect->contextSent('{}'), CallMode::Direct->contextSent('{}')]);
    }
}
