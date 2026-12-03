<?php

declare(strict_types=1);

namespace MiniPaviService\Tests\Http;

use MiniPaviService\Controller\Parameters\NoParameters;
use MiniPaviService\Controller\Request;
use MiniPaviService\Controller\Response\DisplayPage;
use MiniPaviService\Core\Context\ContextSerializer;
use MiniPaviService\Core\Routing\RouterBuilder;
use MiniPaviService\Core\Service;
use MiniPaviService\Core\Sessions;
use MiniPaviService\Gateway\GatewayRequest;
use MiniPaviService\Http\Dispatch\QueryParameterEquals;
use MiniPaviService\Http\ServiceClient;
use MiniPaviService\Message\Messages;
use MiniPaviService\Message\MessagesXmlParser;
use MiniPaviService\Minitel\ConnectionCode;
use MiniPaviService\Tests\Support\CallbackController;
use MiniPaviService\Tests\Support\HttpRequests;
use MiniPaviService\Tests\Support\MemoryClient;
use MiniPaviService\Tests\Support\MemoryLogger;
use MiniPaviService\Vdt\Vdt;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LogLevel;

/**
 * The handler a client of the service gives, for the Dispatcher: the requests it is for, and
 * the service run through the client for them
 */
#[CoversClass(ServiceClient::class)]
final class ServiceClientTest extends TestCase
{
    private Messages $messages;

    private Service $service;

    protected function setUp(): void
    {
        $routes = new RouterBuilder('home');
        $routes->addRoute(
            'home',
            new CallbackController(
                NoParameters::class,
                static fn(Request $request) => new DisplayPage(new Vdt('home')),
            ),
        );
        $router = $routes->build();
        $this->messages = (new MessagesXmlParser())->defaults();
        $this->service = new Service(new Sessions(new ContextSerializer($router), $router), $this->messages);
    }

    public function testRunsTheServiceThroughItsClientForTheRequestsItMatches(): void
    {
        $client = new ServiceClient(
            'api',
            new QueryParameterEquals('api', 'true'),
            new MemoryClient(new GatewayRequest(ConnectionCode::Connect)),
        );

        $handler = $client->handlerFor($this->service, new MemoryLogger());

        self::assertSame('api', $client->name());
        self::assertSame('api', $handler->name());
        self::assertTrue($handler->matches(HttpRequests::to('Mozilla/5.0', ['api' => 'true'])));
        self::assertFalse($handler->matches(HttpRequests::to('Mozilla/5.0', ['web' => 'true'])));
        self::assertSame(
            'home',
            (string) $handler->handle(HttpRequests::to('Mozilla/5.0', ['api' => 'true']))->getBody(),
        );
    }

    public function testLogsWhereItIsTold(): void
    {
        $logger = new MemoryLogger();
        $client = new ServiceClient(
            'api',
            new QueryParameterEquals('api', 'true'),
            new MemoryClient(new GatewayRequest(ConnectionCode::Connect), new \RuntimeException('Cannot write')),
        );

        $response = $client->handlerFor($this->service, $logger)->handle(HttpRequests::to('Mozilla/5.0'));

        self::assertSame(500, $response->getStatusCode());
        self::assertSame([LogLevel::CRITICAL, 'Cannot send the response'], [
            $logger->records[0][0] ?? null,
            $logger->records[0][1] ?? null,
        ]);
    }

    public function testTheGatewaysClientIsForTheRequestsOfTheGateway(): void
    {
        $client = ServiceClient::gateway();

        $handler = $client->handlerFor($this->service, new MemoryLogger());

        self::assertSame('gateway', $client->name());
        self::assertSame('gateway', $handler->name());
        self::assertTrue($handler->matches(HttpRequests::to('MiniPAVI')));
        self::assertFalse($handler->matches(HttpRequests::to('Mozilla/5.0', ['web' => 'true'])));
    }

    public function testTheBrowsersClientIsForBrowsersAskingWebAndShowsTheFontGiven(): void
    {
        // Embedded as it is: any bytes do
        $font = tempnam(sys_get_temp_dir(), prefix: 'font');
        if ($font === false) {
            self::fail('No temporary file');
        }
        file_put_contents($font, data: 'not the Minitel font');
        $client = ServiceClient::web($this->messages, $font);

        try {
            $handler = $client->handlerFor($this->service, new MemoryLogger());
            $html = (string) $handler->handle(HttpRequests::to('Mozilla/5.0', ['web' => 'true']))->getBody();
        } finally {
            unlink($font);
        }

        self::assertSame('web', $client->name());
        self::assertSame('web', $handler->name());
        self::assertTrue($handler->matches(HttpRequests::to('Mozilla/5.0', ['web' => 'true'])));
        self::assertFalse($handler->matches(HttpRequests::to('Mozilla/5.0')));
        self::assertStringContainsString(base64_encode('not the Minitel font'), $html);
        self::assertStringContainsString('home', $html);
    }
}
