<?php

declare(strict_types=1);

namespace MiniPaviService\Tests\Http;

use MiniPaviService\Core\Context\Signing\HmacContextSigner;
use MiniPaviService\Core\Context\Signing\SystemClock;
use MiniPaviService\Gateway\GatewayRequest;
use MiniPaviService\Http\Dispatch\ConditionalRequestHandler;
use MiniPaviService\Http\Dispatch\FromMiniPaviGateway;
use MiniPaviService\Http\Dispatch\QueryParameterEquals;
use MiniPaviService\Http\Emulator\EmulatorConfig;
use MiniPaviService\Http\HandlerWiring;
use MiniPaviService\Http\KernelBuilder;
use MiniPaviService\Http\KeyContextSigning;
use MiniPaviService\Http\NoContextSigning;
use MiniPaviService\Http\PhpHeaderSender;
use MiniPaviService\Http\ServiceClient;
use MiniPaviService\Http\ServiceWiring;
use MiniPaviService\Http\WiredService;
use MiniPaviService\Minitel\ConnectionCode;
use MiniPaviService\Tests\Support\Http\HomeKernels;
use MiniPaviService\Tests\Support\Http\MemoryClient;
use MiniPaviService\Tests\Support\Http\MemoryLogger;
use MiniPaviService\Tests\Support\Http\RecordingHandler;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;
use Psr\Log\LogLevel;

/**
 * Where the Kernel built sends each request: the browsers to the HTML view or to the emulator,
 * the gateway's to its client, and those of the handlers and clients the service gives.
 * Served in separate processes (HomeKernels::serve())
 */
#[CoversClass(HandlerWiring::class)]
#[CoversClass(KernelBuilder::class)]
#[CoversClass(KeyContextSigning::class)]
#[CoversClass(NoContextSigning::class)]
#[CoversClass(PhpHeaderSender::class)]
#[CoversClass(ServiceWiring::class)]
#[CoversClass(WiredService::class)]
final class KernelBuilderDispatchTest extends TestCase
{
    private KernelBuilder $builder;

    protected function setUp(): void
    {
        $this->builder = HomeKernels::builder();
    }

    #[RunInSeparateProcess]
    public function testBrowsersAskingWebGetTheServiceWithASignedContext(): void
    {
        $html = HomeKernels::serve($this->builder->withContextKey('secret'), query: '', path: 'web');

        $context = [];
        preg_match('#name="context" value="([^"]*)"#', $html, $context);
        self::assertSame(
            HomeKernels::HOME_CONTEXT,
            (new HmacContextSigner(new SystemClock(), 'secret'))->verify(html_entity_decode($context[1] ?? '')),
        );
        // The page's title is the service's URL, from the request
        self::assertStringContainsString('<title>http://example.org/Svc/index.php', $html);
    }

    /**
     * As PHP's built-in server (php -S) gives it: the path after the script, as PATH_INFO, and
     * in PHP_SELF
     */
    #[RunInSeparateProcess]
    public function testBrowsersAskingWebAsAPathAfterTheScriptGetTheService(): void
    {
        $html = HomeKernels::serve(
            $this->builder->withContextKey('secret'),
            query: 'route=games',
            path: 'web',
            server: [
                'PHP_SELF' => '/Svc/index.php/web',
                'PATH_INFO' => '/web',
            ],
        );

        self::assertSame(200, http_response_code());
        self::assertStringContainsString('<title>http://example.org/Svc/index.php</title>', $html);
        // The page posts back where it is: /Svc/web, its query kept
        self::assertStringContainsString('<form method="post" class="page">', $html);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function notTheHtmlView(): iterable
    {
        // The query of the HTML view before /web
        yield 'web=true' => ['', 'web=true'];
        yield 'web in another folder' => ['a/web', ''];
        yield 'web after the script' => ['index.php/web', ''];
        yield 'a page of web' => ['web/page', ''];
    }

    #[DataProvider('notTheHtmlView')]
    #[RunInSeparateProcess]
    public function testOtherPathsAreNotTheHtmlView(string $path, string $query): void
    {
        HomeKernels::serve($this->builder->withContextKey('secret'), query: $query, path: $path);

        self::assertSame(302, http_response_code());
    }

    #[RunInSeparateProcess]
    public function testOtherBrowsersAreSentToTheEmulator(): void
    {
        $page = HomeKernels::serve(
            $this->builder
                ->withContextKey('secret')
                ->withEmulator(new EmulatorConfig('http://localhost:8081/', 'ws://localhost:8182/', 'services')),
            query: '',
        );

        self::assertSame(302, http_response_code());
        self::assertSame('', $page);
    }

    /**
     * The emulator last given: logged, as the redirection's Location isn't kept from the command
     * line
     */
    #[RunInSeparateProcess]
    public function testTheEmulatorLastGivenIsUsed(): void
    {
        $logger = new MemoryLogger();
        HomeKernels::serve(
            $this->builder
                ->withContextKey('secret')
                ->withEmulator(new EmulatorConfig('http://first:8081/', 'ws://first:8182/', 'services'))
                ->withEmulator(new EmulatorConfig('http://second:8081/', 'ws://second:8182/', 'services'))
                ->withLogger($logger),
            query: '',
        );

        $urls = array_column(
            array_filter($logger->records, static fn(array $record) => $record[1] === 'Browser sent to the emulator'),
            2,
        );
        self::assertCount(1, $urls);
        self::assertStringStartsWith('http://second:8081/', (string) ($urls[0]['url'] ?? ''));
    }

    #[RunInSeparateProcess]
    public function testHandlersOfTheServiceAreTriedFirst(): void
    {
        $api = new RecordingHandler('api');

        $page = HomeKernels::serve(
            $this->builder
                ->withContextKey('secret')
                ->withHandler(new ConditionalRequestHandler('api', new QueryParameterEquals('web', 'true'), $api)),
            query: 'web=true',
        );

        self::assertSame('api', $page);
        self::assertCount(1, $api->requests);
    }

    #[RunInSeparateProcess]
    public function testEveryHandlerGivenIsKept(): void
    {
        $page = HomeKernels::serve(
            $this->builder
                ->withContextKey('secret')
                ->withHandler(
                    new ConditionalRequestHandler(
                        'first',
                        new QueryParameterEquals('api', 'first'),
                        new RecordingHandler('first'),
                    ),
                )
                ->withHandler(
                    new ConditionalRequestHandler(
                        'second',
                        new QueryParameterEquals('api', 'second'),
                        new RecordingHandler('second'),
                    ),
                ),
            query: 'api=first',
        );

        self::assertSame('first', $page);
    }

    #[RunInSeparateProcess]
    public function testTheGatewaysRequestsGoToTheGatewaysClient(): void
    {
        $logger = new MemoryLogger();

        HomeKernels::serve(
            $this->builder->withContextKey('secret')->withLogger($logger),
            query: '',
            userAgent: 'MiniPAVI',
        );

        self::assertContains([LogLevel::DEBUG, 'Request dispatched', ['handler' => 'gateway']], $logger->records);
    }

    #[RunInSeparateProcess]
    public function testAClientOfTheServiceRunsIt(): void
    {
        $page = HomeKernels::serve(
            $this->builder
                ->withContextKey('secret')
                ->withClient(
                    new ServiceClient(
                        'api',
                        new QueryParameterEquals('api', 'true'),
                        new MemoryClient(new GatewayRequest(ConnectionCode::Connect)),
                    ),
                ),
            query: 'api=true',
        );

        self::assertStringContainsString('HOME', $page);
    }

    /**
     * The framework's clients come before the service's: a service's client for the requests
     * of one of them only gets them by taking its name
     */
    #[RunInSeparateProcess]
    public function testAClientNamedLikeAnotherReplacesItInItsPlace(): void
    {
        $other = new MemoryClient(new GatewayRequest(ConnectionCode::Connect));
        $replacing = new MemoryClient(new GatewayRequest(ConnectionCode::Connect));

        HomeKernels::serve(
            $this->builder
                ->withContextKey('secret')
                ->withClient(new ServiceClient('other', new QueryParameterEquals('web', 'true'), $other))
                ->withClient(new ServiceClient('web', new QueryParameterEquals('web', 'true'), $replacing)),
            query: 'web=true',
        );

        self::assertCount(1, $replacing->responded);
        self::assertSame([], $other->responded);
    }

    #[RunInSeparateProcess]
    public function testAClientNamedGatewayReplacesTheGatewaysClient(): void
    {
        $gateway = new MemoryClient(new GatewayRequest(ConnectionCode::Connect));

        HomeKernels::serve(
            $this->builder
                ->withContextKey('secret')
                ->withClient(new ServiceClient('gateway', new FromMiniPaviGateway(), $gateway)),
            query: '',
            userAgent: 'MiniPAVI',
        );

        self::assertCount(1, $gateway->responded);
    }

    /**
     * A name PHP would take as an integer key
     */
    #[RunInSeparateProcess]
    public function testAClientNamedLikeANumberReplacesTheOneOfThatName(): void
    {
        $first = new MemoryClient(new GatewayRequest(ConnectionCode::Connect));
        $second = new MemoryClient(new GatewayRequest(ConnectionCode::Connect));

        HomeKernels::serve(
            $this->builder
                ->withContextKey('secret')
                ->withClient(new ServiceClient('1', new QueryParameterEquals('api', 'true'), $first))
                ->withClient(new ServiceClient('1', new QueryParameterEquals('api', 'true'), $second)),
            query: 'api=true',
        );

        self::assertCount(1, $second->responded);
        self::assertSame([], $first->responded);
    }
}
