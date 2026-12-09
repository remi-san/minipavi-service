<?php

declare(strict_types=1);

namespace MiniPaviService\Tests\Client\MiniPavi;

use MiniPaviService\Client\ClientExchange;
use MiniPaviService\Client\MiniPavi\MiniPaviClient;
use MiniPaviService\Client\MiniPavi\MiniPaviCommandWriter;
use MiniPaviService\Client\MiniPavi\MiniPaviExchange;
use MiniPaviService\Gateway\Command\CallMode;
use MiniPaviService\Gateway\Command\FormCommand;
use MiniPaviService\Gateway\Command\InputCommand;
use MiniPaviService\Gateway\Command\ServiceCallCommand;
use MiniPaviService\Gateway\GatewayRequest;
use MiniPaviService\Gateway\GatewayResponse;
use MiniPaviService\Minitel\FormField;
use MiniPaviService\Minitel\FunctionKey;
use MiniPaviService\Minitel\InputField;
use MiniPaviService\Minitel\InputForm;
use MiniPaviService\Minitel\InputValues;
use MiniPaviService\Minitel\Position;
use MiniPaviService\Minitel\Span;
use MiniPaviService\Tests\Support\Http\HttpRequests;
use MiniPaviService\Tests\Support\Http\MemoryMiniPaviGateway;
use MiniPaviService\Tests\Support\Http\QueuedResponder;
use MiniPaviService\Vdt\Vdt;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Through a gateway of the tests: the request it reads, and what it is sent for each command
 * (MiniPaviCliGatewayTest checks what MiniPaviCli makes of them)
 */
#[CoversClass(MiniPaviClient::class)]
#[CoversClass(MiniPaviCommandWriter::class)]
#[CoversClass(MiniPaviExchange::class)]
final class MiniPaviClientTest extends TestCase
{
    // The service's URL, sent to the gateway as the next one to call
    private const SERVICE_URL = 'http://services/Svc/index.php';

    public function testGivesTheRequestTheGatewayReads(): void
    {
        $request = new GatewayRequest(FunctionKey::Send, ['ab'], '{"route":"home"}');

        $exchange = (new MiniPaviClient(new MemoryMiniPaviGateway($request)))->exchange(
            HttpRequests::to('MiniPAVI'),
            self::SERVICE_URL,
        );

        self::assertSame($request, $exchange->request());
    }

    public function testFailsWhenTheGatewayCantReadTheRequest(): void
    {
        $this->expectExceptionObject($failure = new \Exception('Not JSON'));

        (new MiniPaviClient(new MemoryMiniPaviGateway($failure)))->exchange(
            HttpRequests::to('MiniPAVI'),
            self::SERVICE_URL,
        );
    }

    public function testARequestItCouldntReadIsEmpty(): void
    {
        $gateway = new MemoryMiniPaviGateway();

        $request = (new MiniPaviClient($gateway))
            ->unreadable(self::SERVICE_URL)
            ->request();

        self::assertNull($request->key);
        self::assertSame([], $request->content);
        self::assertSame('', $request->context);
        // Not read again
        self::assertSame(0, $gateway->reads);
    }

    public function testRespondsToARequestItCouldntReadAtThisService(): void
    {
        $gateway = new MemoryMiniPaviGateway();
        $vdt = new Vdt('Erreur');

        (new MiniPaviClient($gateway))
            ->unreadable('http://services/Other/index.php')
            ->respond(new GatewayResponse($vdt, '{}'), new QueuedResponder());

        self::assertSame([['waitForKey', $vdt, 'http://services/Other/index.php', '{}']], $gateway->sent);
    }

    public function testRespondsWithWhatTheGatewayIsSent(): void
    {
        $gateway = new MemoryMiniPaviGateway(new GatewayRequest(FunctionKey::Send));
        $vdt = new Vdt('Hello');

        $httpResponse = $this->exchange($gateway)->respond(
            new GatewayResponse($vdt, '{"route":"home"}'),
            new QueuedResponder(),
        );

        self::assertSame(200, $httpResponse->getStatusCode());
        self::assertSame('response 1', (string) $httpResponse->getBody());
        // Waits for a key, then calls this service
        self::assertSame([['waitForKey', $vdt, self::SERVICE_URL, '{"route":"home"}']], $gateway->sent);
    }

    public function testSendsTheFieldToRead(): void
    {
        $gateway = new MemoryMiniPaviGateway(new GatewayRequest(FunctionKey::Send));
        $vdt = new Vdt('Code ?');
        $input = new InputCommand(new InputField(new Span(new Position(20, 5), 10)), InputValues::lines('abc'));

        $this->exchange($gateway)->respond(new GatewayResponse($vdt, '{}', command: $input), new QueuedResponder());

        self::assertSame([['readInput', $vdt, self::SERVICE_URL, '{}', $input]], $gateway->sent);
    }

    public function testSendsTheFormToRead(): void
    {
        $gateway = new MemoryMiniPaviGateway(new GatewayRequest(FunctionKey::Send));
        $vdt = new Vdt('Nom ?');
        $form = new FormCommand(new InputForm([new FormField('name', new Span(new Position(20, 5), 10))]));

        $this->exchange($gateway)->respond(new GatewayResponse($vdt, '{}', command: $form), new QueuedResponder());

        self::assertSame([['readForm', $vdt, self::SERVICE_URL, '{}', $form]], $gateway->sent);
    }

    public function testSendsTheUserToAnotherService(): void
    {
        $gateway = new MemoryMiniPaviGateway(new GatewayRequest(FunctionKey::Send));
        $vdt = new Vdt('');

        $call = new ServiceCallCommand('https://example.org/service', CallMode::Connect);

        $this->exchange($gateway)->respond(new GatewayResponse($vdt, '{}', $call), new QueuedResponder());

        self::assertSame([['callService', $vdt, '{}', $call]], $gateway->sent);
    }

    private function exchange(MemoryMiniPaviGateway $gateway): ClientExchange
    {
        return (new MiniPaviClient($gateway))->exchange(HttpRequests::to('MiniPAVI'), self::SERVICE_URL);
    }
}
