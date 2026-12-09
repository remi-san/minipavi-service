<?php

declare(strict_types=1);

namespace MiniPaviService\Tests\Http;

use MiniPaviService\Client\Html\HtmlFont;
use MiniPaviService\Controller\Parameters\NoParameters;
use MiniPaviService\Controller\Request;
use MiniPaviService\Controller\Response\DisplayPage;
use MiniPaviService\Core\Context\ContextSerializer;
use MiniPaviService\Core\Routing\RouterBuilder;
use MiniPaviService\Core\Service;
use MiniPaviService\Core\Sessions;
use MiniPaviService\Gateway\GatewayRequest;
use MiniPaviService\Http\Dispatch\AtHtmlFontUrl;
use MiniPaviService\Http\Dispatch\ConditionalRequestHandler;
use MiniPaviService\Http\Dispatch\QueryParameterEquals;
use MiniPaviService\Http\ServiceClient;
use MiniPaviService\Message\Messages;
use MiniPaviService\Message\MessagesXmlParser;
use MiniPaviService\Minitel\ConnectionCode;
use MiniPaviService\Tests\Support\CallbackController;
use MiniPaviService\Tests\Support\HttpRequests;
use MiniPaviService\Tests\Support\MemoryClient;
use MiniPaviService\Tests\Support\MemoryFiles;
use MiniPaviService\Tests\Support\MemoryLogger;
use MiniPaviService\Vdt\Vdt;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Log\LogLevel;

/**
 * The handler a client of the service gives, for the Dispatcher: the requests it is for, and
 * the service run through the client for them
 */
#[CoversClass(AtHtmlFontUrl::class)]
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

        $handlers = $client->handlersFor($this->service, new MemoryLogger());
        self::assertCount(1, $handlers);
        $handler = $handlers[0];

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

        $response = $client->handlersFor($this->service, $logger)[0]->handle(HttpRequests::to('Mozilla/5.0'));

        self::assertSame(500, $response->getStatusCode());
        self::assertSame([LogLevel::CRITICAL, 'Cannot send the response'], [
            $logger->records[0][0] ?? null,
            $logger->records[0][1] ?? null,
        ]);
    }

    public function testTheGatewaysClientIsForTheRequestsOfTheGateway(): void
    {
        $client = ServiceClient::gateway();

        $handlers = $client->handlersFor($this->service, new MemoryLogger());
        self::assertCount(1, $handlers);
        $handler = $handlers[0];

        self::assertSame('gateway', $client->name());
        self::assertSame('gateway', $handler->name());
        self::assertTrue($handler->matches(HttpRequests::to('MiniPAVI')));
        self::assertFalse($handler->matches(HttpRequests::to('Mozilla/5.0', ['web' => 'true'])));
    }

    public function testTheBrowsersClientIsForBrowsersAskingWebAndLinksItsFont(): void
    {
        $client = ServiceClient::web($this->messages, new HtmlFont('/font.ttf', new MemoryFiles([
            '/font.ttf' => 'FONT',
        ])));
        $page = HttpRequests::to('Mozilla/5.0', ['web' => 'true']);

        $handler = self::handlerOf($client->handlersFor($this->service, new MemoryLogger()), $page) ?? self::fail(
            'No handler',
        );
        $html = (string) $handler->handle($page)->getBody();

        self::assertSame('web', $client->name());
        self::assertSame('web', $handler->name());
        self::assertNull(self::handlerOf(
            $client->handlersFor($this->service, new MemoryLogger()),
            HttpRequests::to('Mozilla/5.0'),
        ));
        self::assertStringContainsString('src: url("http://services/Svc/fonts/Minitel.ttf")', $html);
        self::assertStringNotContainsString(base64_encode('FONT'), $html);
        self::assertStringContainsString('home', $html);
    }

    public function testTheBrowsersClientServesItsFontAtItsUrlForBrowsersToKeep(): void
    {
        $client = ServiceClient::web($this->messages, new HtmlFont('/font.ttf', new MemoryFiles([
            '/font.ttf' => 'FONT',
        ])));
        // Whatever its query, even web=true
        $font = HttpRequests::at('fonts/Minitel.ttf', ['web' => 'true']);

        $handler = self::handlerOf($client->handlersFor($this->service, new MemoryLogger()), $font) ?? self::fail(
            'No handler',
        );
        $response = $handler->handle($font);

        self::assertSame('web-font', $handler->name());
        self::assertSame(200, $response->getStatusCode());
        self::assertSame(['font/ttf'], $response->getHeader('Content-Type'));
        self::assertSame(['public, max-age=31536000'], $response->getHeader('Cache-Control'));
        self::assertSame('FONT', (string) $response->getBody());
        // Only there, next to the script
        foreach (['fonts/Minitel.ttf/', 'fonts/minitel.ttf', 'Minitel.ttf', 'fonts/Other.ttf'] as $path) {
            self::assertNull(
                self::handlerOf($client->handlersFor($this->service, new MemoryLogger()), HttpRequests::at($path)),
                $path,
            );
        }
    }

    /**
     * The handler the Dispatcher would take for the request, of these, tried in their order;
     * null for none
     *
     * @param list<ConditionalRequestHandler> $handlers
     */
    private static function handlerOf(array $handlers, ServerRequestInterface $request): ?ConditionalRequestHandler
    {
        foreach ($handlers as $handler) {
            if ($handler->matches($request)) {
                return $handler;
            }
        }

        return null;
    }
}
