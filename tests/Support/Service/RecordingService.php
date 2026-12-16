<?php

declare(strict_types=1);

namespace MiniPaviService\Tests\Support\Service;

use MiniPaviService\Controller\ControllerState;
use MiniPaviService\Controller\Pagination\PageParameters;
use MiniPaviService\Controller\Parameters\NoParameters;
use MiniPaviService\Controller\Parameters\Parameters;
use MiniPaviService\Controller\Request;
use MiniPaviService\Controller\Response;
use MiniPaviService\Controller\Response\ChangePage;
use MiniPaviService\Controller\Response\DisplayPage;
use MiniPaviService\Core\Context\ContextSerializer;
use MiniPaviService\Core\Routing\Router;
use MiniPaviService\Core\Routing\RouterBuilder;
use MiniPaviService\Core\Service;
use MiniPaviService\Core\Sessions;
use MiniPaviService\Gateway\GatewayRequest;
use MiniPaviService\Gateway\GatewayResponse;
use MiniPaviService\Message\FrameworkMessage;
use MiniPaviService\Message\MessagesXmlParser;
use MiniPaviService\Minitel\ConnectionCode;
use MiniPaviService\Minitel\FunctionKey;
use MiniPaviService\Minitel\Terminal;
use MiniPaviService\Tests\Support\Http\MemoryLogger;
use MiniPaviService\Vdt\Screen\Screen;
use MiniPaviService\Vdt\Vdt;
use PHPUnit\Framework\Assert;
use Psr\Log\LogLevel;

/**
 * A service of test routes, as the gateway sees it (Service::handle()), each response's
 * context given back with the next request. It records the requests each controller runs on,
 * and what the service logs.
 */
final class RecordingService
{
    public const TERMINAL_ADDRESS = '192.0.2.1';

    public readonly MemoryLogger $logger;

    public readonly Terminal $terminal;

    /** @var array<string, list<Request<ControllerState, Parameters>>> requests each controller ran on, by route */
    private array $requests = [];

    private RouterBuilder $routes;

    // Page changes the service allows in one request
    private int $maxPageChanges = 10;

    public function __construct()
    {
        $this->logger = new MemoryLogger();
        $this->terminal = new Terminal(self::TERMINAL_ADDRESS, 'websocket', 'Cv5');
        $this->routes = $this->routesStartingAt('menu');
    }

    /**
     * New connections start at route
     */
    public function startAt(string $route): void
    {
        $this->routes = $this->routesStartingAt($route);
    }

    /**
     * The service allows that many page changes in one request
     */
    public function allowPageChanges(int $maxPageChanges): void
    {
        $this->maxPageChanges = $maxPageChanges;
    }

    /**
     * The router of the routes, for a service built otherwise
     */
    public function router(): Router
    {
        return $this->routes->build();
    }

    /**
     * Response of the service to the request of the gateway
     */
    public function handle(GatewayRequest $request): ?GatewayResponse
    {
        return $this->service()->handle($request);
    }

    /**
     * The service of the routes, logging to the logger
     */
    public function service(): Service
    {
        $router = $this->routes->build();

        return new Service(
            new Sessions(new ContextSerializer($router), $router, $this->maxPageChanges),
            (new MessagesXmlParser())->defaults(),
            $this->logger,
        );
    }

    public function connect(): GatewayResponse
    {
        return (
            $this->handle(new GatewayRequest(ConnectionCode::Connect, terminal: $this->terminal)) ?? Assert::fail(
                'No response',
            )
        );
    }

    /**
     * Response to a key pressed after the previous response, with its context, as the gateway
     * sends it
     *
     * @param list<string> $content
     */
    public function press(GatewayResponse $previous, FunctionKey $key, array $content = []): GatewayResponse
    {
        return (
            $this->handle(new GatewayRequest($key, $content, $previous->context, $this->terminal)) ?? Assert::fail(
                'No response',
            )
        );
    }

    /**
     * Response when the menu goes to route
     */
    public function goTo(string $route): GatewayResponse
    {
        return $this->press($this->connect(), key: FunctionKey::Next, content: [$route]);
    }

    /**
     * Response of the service on a connection, when the controller of its default route
     * (respond) returns response
     *
     * @param Response<ControllerState> $response
     */
    public function responseTo(Response $response): GatewayResponse
    {
        $this->routes = $this->routesStartingAt('respond');
        $this->routes->addRoute('respond', $this->controller(
            'respond',
            PageParameters::class,
            static fn(Request $request) => $response,
        ));

        return $this->connect();
    }

    /**
     * Request the controller of the response (responseTo()) runs on, when the user presses a
     * key after it
     *
     * @return Request<ControllerState, Parameters>
     */
    public function nextRequest(GatewayResponse $response): Request
    {
        $this->press($response, key: FunctionKey::Send);

        return $this->lastRequest('respond');
    }

    /**
     * Requests the controllers ran on, by route
     *
     * @return array<string, list<Request<ControllerState, Parameters>>>
     */
    public function requests(): array
    {
        return $this->requests;
    }

    /**
     * Forgets the requests the controllers ran on so far
     */
    public function forgetRequests(): void
    {
        $this->requests = [];
    }

    /**
     * @return Request<ControllerState, Parameters>
     */
    public function lastRequest(string $route): Request
    {
        $requests = $this->requests[$route] ?? [];

        return $requests[\count($requests) - 1] ?? Assert::fail("{$route} didn't run");
    }

    /**
     * Failure logged as an error: always with the same message, the failure in its context
     */
    public function error(): \Throwable
    {
        foreach ($this->logger->records as [$level, $message, $context]) {
            if ($level !== LogLevel::ERROR) {
                continue;
            }
            Assert::assertSame('Error serving the request', $message);
            $exception = $context['exception'] ?? null;
            Assert::assertInstanceOf(\Throwable::class, $exception);

            return $exception;
        }

        Assert::fail('No error logged');
    }

    /**
     * Context refused, logged as a warning as any refused request, the only thing logged:
     * always with the same message, the refusal in its context
     */
    public function refusedContext(): \Throwable
    {
        Assert::assertCount(1, $this->logger->records);
        [[$level, $message, $context]] = $this->logger->records;
        Assert::assertSame(LogLevel::WARNING, $level);
        Assert::assertSame('Request refused', $message);
        $exception = $context['exception'] ?? null;
        Assert::assertInstanceOf(\Throwable::class, $exception);

        return $exception;
    }

    /**
     * Levels of what was logged, in order
     *
     * @return list<mixed>
     */
    public function levels(): array
    {
        return array_column($this->logger->records, 0);
    }

    /**
     * Controller recording the requests it runs on
     *
     * @template TParameters of Parameters
     *
     * @param class-string<TParameters> $parametersType
     * @param \Closure(Request<ControllerState, TParameters>): Response<ControllerState> $run
     *
     * @return CallbackController<TParameters>
     */
    public function controller(string $route, string $parametersType, \Closure $run): CallbackController
    {
        return new CallbackController(
            $parametersType,
            /**
             * @param Request<ControllerState, TParameters> $request
             *
             * @return Response<ControllerState>
             */
            function (Request $request) use ($route, $run): Response {
                $this->requests[$route][] = $request;

                return $run($request);
            },
        );
    }

    /**
     * The framework's error message, as the service shows it
     */
    public static function errorMessage(): string
    {
        return (new MessagesXmlParser())->defaults()->get(FrameworkMessage::Error);
    }

    /**
     * Status line the response shows
     */
    public static function line0(?GatewayResponse $response): string
    {
        return Screen::of($response->vdt ?? Assert::fail('No response'))->line(0);
    }

    /**
     * Videotex content of a response
     */
    public static function contentOf(?GatewayResponse $response): string
    {
        return $response?->vdt->toString() ?? Assert::fail('No response');
    }

    /**
     * The routes of the tests, new connections starting at defaultRoute
     */
    private function routesStartingAt(string $defaultRoute): RouterBuilder
    {
        $routes = new RouterBuilder($defaultRoute);
        $routes->addRoute('menu', $this->controller(
            'menu',
            NoParameters::class,
            static fn(Request $request) => match ($request->functionKey()) {
                FunctionKey::Send => new ChangePage('directory', new PageParameters(1)),
                FunctionKey::Next => new ChangePage($request->contentAsString()),
                default => new DisplayPage(new Vdt('menu')),
            },
        ));
        $routes->addRoute('directory', $this->controller(
            'directory',
            PageParameters::class,
            static fn(Request $request) => match (true) {
                $request->functionKey() === FunctionKey::Summary => new ChangePage('menu'),
                $request->state === ControllerState::ReadInput => new DisplayPage(Vdt::text(
                    'code ' . $request->contentAsString(),
                )),
                default => new DisplayPage(new Vdt('directory'), parameters: new PageParameters(2)),
            },
        ));
        $routes->addRoute('broken', $this->controller(
            'broken',
            NoParameters::class,
            static fn(Request $request) => throw new \RuntimeException('Template data missing'),
        ));
        // Two controllers changing to each other
        $routes->addRoute('ping', $this->controller(
            'ping',
            NoParameters::class,
            static fn(Request $request) => new ChangePage('pong'),
        ));
        $routes->addRoute('pong', $this->controller(
            'pong',
            NoParameters::class,
            static fn(Request $request) => new ChangePage('ping'),
        ));
        // Keeps parameters of another class than it declares
        $routes->addRoute('mistyped', $this->controller(
            'mistyped',
            NoParameters::class,
            static fn(Request $request) => new DisplayPage(new Vdt('x'), parameters: new PageParameters(1)),
        ));

        // Keeps more than the context can hold
        $routes->addRoute('hoarding', $this->controller(
            'hoarding',
            QueryParameters::class,
            static fn(Request $request) => new DisplayPage(
                new Vdt('hoarding'),
                parameters: new QueryParameters(str_repeat('a', times: 64_000)),
            ),
        ));

        return $routes;
    }
}
