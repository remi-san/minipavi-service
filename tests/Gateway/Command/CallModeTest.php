<?php

declare(strict_types=1);

namespace MiniPaviService\Tests\Gateway\Command;

use MiniPaviService\Gateway\Command\CallMode;
use MiniPaviService\Gateway\GatewayRequest;
use MiniPaviService\Minitel\ConnectionCode;
use MiniPaviService\Tests\Support\Context\GivenContexts;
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

    /**
     * A new connection gets a new session's context, carrying nothing of this one; the
     * continuation of the session, the session's
     */
    public function testOnlyTheContinuationOfTheSessionSendsTheSessionsContext(): void
    {
        $contexts = new GivenContexts(session: '{"route":"here"}', newSession: '{"route":"home"}');

        self::assertSame(['{"route":"home"}', '{"route":"here"}'], [
            CallMode::Connect->contextSent($contexts),
            CallMode::Direct->contextSent($contexts),
        ]);
    }
}
