<?php

declare(strict_types=1);

namespace MiniPaviService\Tests\Http;

use MiniPaviService\Client\MiniPavi\MiniPaviClient;
use MiniPaviService\Client\MiniPavi\UnreadableGatewayRequestException;
use MiniPaviService\Controller\Request;
use MiniPaviService\Controller\Response\DisplayPage;
use MiniPaviService\Controller\Response\RunCommand;
use MiniPaviService\Core\Context\ContextSerializer;
use MiniPaviService\Core\Context\Signing\ContextSigner;
use MiniPaviService\Core\Context\Signing\ForgedContextException;
use MiniPaviService\Core\Context\Signing\HmacContextSigner;
use MiniPaviService\Core\Context\Signing\SystemClock;
use MiniPaviService\Core\Service;
use MiniPaviService\Core\Sessions;
use MiniPaviService\Gateway\GatewayRequest;
use MiniPaviService\Gateway\RefusedRequestException;
use MiniPaviService\Http\ServiceRunner;
use MiniPaviService\Message\FrameworkMessage;
use MiniPaviService\Message\MessagesXmlParser;
use MiniPaviService\Minitel\ConnectionCode;
use MiniPaviService\Minitel\FunctionKey;
use MiniPaviService\Tests\Support\Http\BrowserPages;
use MiniPaviService\Tests\Support\Http\HtmlClients;
use MiniPaviService\Tests\Support\Http\HttpRequests;
use MiniPaviService\Tests\Support\Http\MemoryClient;
use MiniPaviService\Tests\Support\Http\MemoryLogger;
use MiniPaviService\Tests\Support\Service\Routers;
use MiniPaviService\Vdt\Vdt;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;
use Psr\Log\LogLevel;

#[CoversClass(ServiceRunner::class)]
final class ServiceRunnerTest extends TestCase
{
    private const HOME_CONTEXT = '{"route":"home","states":{"home":"read-input"},"parameters":{"home":{}}}';

    private MemoryLogger $logger;

    private Service $service;

    protected function setUp(): void
    {
        $router = Routers::showing(new Vdt('home'));
        $this->logger = new MemoryLogger();
        $this->service = new Service(
            new Sessions(new ContextSerializer($router), $router),
            (new MessagesXmlParser())->defaults(),
            logger: $this->logger,
        );
    }

    public function testGivesTheHttpResponseOfTheClientForTheResponse(): void
    {
        $client = new MemoryClient(new GatewayRequest(ConnectionCode::Connect));

        $httpResponse = (new ServiceRunner($this->service, $client))->handle(HttpRequests::to('MiniPAVI'));

        self::assertSame('home', (string) $httpResponse->getBody());
        [[$request, $response]] = $client->responded;
        self::assertEquals(new Vdt('home'), $response->vdt);
        // The URL of the service, computed by WithUrls, goes to the client
        self::assertSame(['http://services/Svc/index.php'], $client->serviceUrls);
        self::assertEquals(new GatewayRequest(ConnectionCode::Connect), $request);
    }

    public function testRespondsToARequestThatCantBeReadWithAnError(): void
    {
        $client = new MemoryClient(new \RuntimeException('Not JSON'));

        (new ServiceRunner($this->service, $client))->handle(HttpRequests::to('MiniPAVI'));

        [[$request, $response]] = $client->responded;
        self::assertEquals(
            Vdt::line0((new MessagesXmlParser())->defaults()->get(FrameworkMessage::Error)),
            $response->vdt,
        );
        // Responded to through the client, for a request it couldn't read: at the service's URL
        self::assertEquals(new GatewayRequest(null), $request);
        self::assertSame(['http://services/Svc/index.php', 'http://services/Svc/index.php'], $client->serviceUrls);
        self::assertSame([LogLevel::ERROR, 'Error serving the request'], [
            $this->logger->records[0][0],
            $this->logger->records[0][1],
        ]);
        $error = $this->logger->records[0][2]['exception'] ?? null;
        self::assertInstanceOf(\Throwable::class, $error);
        self::assertSame('Not JSON', $error->getMessage());
    }

    public function testRespondsToARequestTheClientRefusesWithAnErrorLoggedAsAWarning(): void
    {
        // E.g. a page the browser posted back that the web client doesn't read: anyone can send
        // one, so it isn't an error of the service
        $refusal = new class('Forged page') extends \RuntimeException implements RefusedRequestException {};
        $client = new MemoryClient($refusal);

        (new ServiceRunner($this->service, $client))->handle(HttpRequests::to('Mozilla/5.0'));

        [[$request, $response]] = $client->responded;
        self::assertEquals(
            Vdt::line0((new MessagesXmlParser())->defaults()->get(FrameworkMessage::Error)),
            $response->vdt,
        );
        // Responded to through the client, for a request it couldn't read
        self::assertEquals(new GatewayRequest(null), $request);
        self::assertSame([[LogLevel::WARNING, 'Request refused', ['exception' => $refusal]]], $this->logger->records);
    }

    public function testAFailureAfterTheRequestWasReadIsRespondedToThroughTheExchangeRead(): void
    {
        $client = new MemoryClient(
            new GatewayRequest(FunctionKey::Send, [], 'context'),
            requestFailure: new \RuntimeException('Gone'),
        );

        (new ServiceRunner($this->service, $client))->handle(HttpRequests::to('MiniPAVI'));

        // Not an exchange of a request that couldn't be read: the one read, e.g. with its page
        self::assertSame(['http://services/Svc/index.php'], $client->serviceUrls);
        [[$request, $response]] = $client->responded;
        self::assertEquals(new GatewayRequest(FunctionKey::Send, [], 'context'), $request);
        self::assertEquals(
            Vdt::line0((new MessagesXmlParser())->defaults()->get(FrameworkMessage::Error)),
            $response->vdt,
        );
    }

    public function testTheServiceChecksTheContextOfTheRequestAndSignsTheOneOfTheResponse(): void
    {
        $signer = new HmacContextSigner(new SystemClock(), 'secret');
        $client = new MemoryClient(
            new GatewayRequest(FunctionKey::Send, [], $signer->sign('{"route":"home","states":{},"parameters":{}}')),
        );

        (new ServiceRunner($this->signingService($signer), $client))->handle(HttpRequests::to('MiniPAVI'));

        [[$request, $response]] = $client->responded;
        self::assertEquals(new Vdt('home'), $response->vdt);
        self::assertSame(
            '{"route":"home","states":{"home":"read-input"},"parameters":{"home":{}}}',
            $signer->verify($response->context),
        );
        // The client gets the request it read, its context still signed
        self::assertSame($signer->sign('{"route":"home","states":{},"parameters":{}}'), $request->context);
    }

    public function testTheServiceRespondsToAForgedContextWithAnErrorWithASignedContext(): void
    {
        $signer = new HmacContextSigner(new SystemClock(), 'secret');
        $client = new MemoryClient(
            new GatewayRequest(FunctionKey::Send, [], '{"route":"home","states":{},"parameters":{}}'),
        );

        (new ServiceRunner($this->signingService($signer), $client))->handle(HttpRequests::to('MiniPAVI'));

        [[, $response]] = $client->responded;
        self::assertEquals(
            Vdt::line0((new MessagesXmlParser())->defaults()->get(FrameworkMessage::Error)),
            $response->vdt,
        );
        self::assertSame('{"route":"home","states":{},"parameters":{}}', $signer->verify($response->context));
        self::assertInstanceOf(ForgedContextException::class, $this->logger->records[0][2]['exception'] ?? null);
    }

    public function testNoResponseToADisconnection(): void
    {
        $client = new MemoryClient(new GatewayRequest(ConnectionCode::Disconnect));

        $httpResponse = (new ServiceRunner($this->service, $client))->handle(HttpRequests::to('MiniPAVI'));

        self::assertSame(204, $httpResponse->getStatusCode());
        self::assertSame('', (string) $httpResponse->getBody());
        self::assertSame([], $client->responded);
    }

    public function testLogsAResponseThatCantBeGiven(): void
    {
        $logger = new MemoryLogger();
        $client = new MemoryClient(
            new GatewayRequest(ConnectionCode::Connect),
            new \RuntimeException('Connection reset'),
        );

        $httpResponse = (new ServiceRunner($this->service, $client, $logger))->handle(HttpRequests::to('MiniPAVI'));

        self::assertSame(500, $httpResponse->getStatusCode());
        self::assertSame([LogLevel::CRITICAL, 'Cannot send the response'], [
            $logger->records[0][0],
            $logger->records[0][1],
        ]);
        $error = $logger->records[0][2]['exception'] ?? null;
        self::assertInstanceOf(\Throwable::class, $error);
        self::assertSame('Connection reset', $error->getMessage());
    }

    public function testLogsAnUnreadableRequestThatTheClientCantRespondTo(): void
    {
        $logger = new MemoryLogger();
        $client = new MemoryClient(
            new \RuntimeException('Not JSON'),
            unreadableFailure: new \RuntimeException('Connection reset'),
        );

        $httpResponse = (new ServiceRunner($this->service, $client, $logger))->handle(HttpRequests::to('MiniPAVI'));

        self::assertSame(500, $httpResponse->getStatusCode());
        self::assertSame([], $client->responded);
        // The request's error, logged by the service, then why it couldn't be responded to
        self::assertSame([LogLevel::ERROR, 'Error serving the request'], [
            $this->logger->records[0][0],
            $this->logger->records[0][1],
        ]);
        $error = $this->logger->records[0][2]['exception'] ?? null;
        self::assertInstanceOf(\Throwable::class, $error);
        self::assertSame('Not JSON', $error->getMessage());
        self::assertSame([LogLevel::CRITICAL, 'Cannot send the response'], [
            $logger->records[0][0],
            $logger->records[0][1],
        ]);
        $failure = $logger->records[0][2]['exception'] ?? null;
        self::assertInstanceOf(\Throwable::class, $failure);
        self::assertSame('Connection reset', $failure->getMessage());
    }

    /**
     * With the gateway's client. In a separate process: MiniPaviCli::start() reads the body of
     * the request (empty here, so not JSON), and MiniPaviCli::send() writes the response,
     * captured as the body of the HTTP response
     */
    #[RunInSeparateProcess]
    public function testRespondsToAnUnreadableRequestOfTheGatewayWithAnError(): void
    {
        $_SERVER['HTTP_USER_AGENT'] = 'MiniPAVI';

        ob_start();
        try {
            $httpResponse = (new ServiceRunner($this->service, new MiniPaviClient()))->handle(HttpRequests::to(
                'MiniPAVI',
            ));
        } finally {
            $output = (string) ob_get_clean();
        }

        self::assertSame('', $output);
        $response = json_decode((string) $httpResponse->getBody(), associative: true);
        self::assertIsArray($response);
        self::assertSame(
            base64_encode(Vdt::line0((new MessagesXmlParser())->defaults()->get(FrameworkMessage::Error))->toString()),
            $response['content'] ?? null,
        );
        self::assertSame('{"route":"home","states":{},"parameters":{}}', $response['context'] ?? null);
        self::assertSame('http://services/Svc/index.php', $response['next'] ?? null);
        // Anyone can post a body that isn't JSON: it isn't an error of the service
        self::assertSame([LogLevel::WARNING, 'Request refused'], [
            $this->logger->records[0][0] ?? null,
            $this->logger->records[0][1] ?? null,
        ]);
        self::assertInstanceOf(
            UnreadableGatewayRequestException::class,
            $this->logger->records[0][2]['exception'] ?? null,
        );
    }

    /**
     * The service of the tests, signing its contexts with signer
     */
    /**
     * In the web view, a connectTo() the service's own URL is a new connection, as the
     * gateway's DIRECTCNX: made at once, with a new session's context, it starts a new session
     * at the default route, whose context the next key goes on with
     */
    public function testTheWebViewConnectsToTheServiceItselfAsANewSession(): void
    {
        $signer = new HmacContextSigner(new SystemClock(), 'secret');
        $router = Routers::responding(static fn(Request $request) => $request->functionKey() === FunctionKey::Send
            ? RunCommand::connectTo(HtmlClients::SERVICE_URL, Vdt::text('Bye'))
            : new DisplayPage(Vdt::text('Home')));
        $service = new Service(
            new Sessions(new ContextSerializer($router, $signer), $router),
            (new MessagesXmlParser())->defaults(),
            logger: $this->logger,
        );
        $runner = new ServiceRunner($service, HtmlClients::client());
        $home = (string) $runner->handle(HttpRequests::posting('Mozilla/5.0', [], []))->getBody();

        $html = (string) $runner->handle(HttpRequests::posting('Mozilla/5.0', [], ['key' => 'ENVOI']
        + BrowserPages::hiddenValues($home)))->getBody();

        self::assertSame('HomeByeHome', trim(BrowserPages::shownText($html)));
        $context = BrowserPages::hiddenValues($html)['context'] ?? '';
        self::assertSame(self::HOME_CONTEXT, $signer->verify($context));
        // The next key goes on in the new session
        $next = (string) $runner->handle(HttpRequests::posting('Mozilla/5.0', [], ['key' => 'SUITE']
        + BrowserPages::hiddenValues($html)))->getBody();
        self::assertSame('HomeByeHomeHome', trim(BrowserPages::shownText($next)));
        // Connections only, no error: the connection, then the DIRECTCNX
        self::assertSame(
            [
                [LogLevel::INFO, 'Connection', ['fctn' => 'CNX']],
                [LogLevel::INFO, 'Connection', ['fctn' => 'DIRECTCNX']],
            ],
            $this->logger->records,
        );
    }

    private function signingService(ContextSigner $signer): Service
    {
        $router = Routers::showing(new Vdt('home'));

        return new Service(
            new Sessions(new ContextSerializer($router, $signer), $router),
            (new MessagesXmlParser())->defaults(),
            logger: $this->logger,
        );
    }
}
