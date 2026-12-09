<?php

declare(strict_types=1);

namespace MiniPaviService\Tests\Http;

use MiniPaviService\Client\Html\HtmlFont;
use MiniPaviService\Controller\Parameters\NoParameters;
use MiniPaviService\Controller\Request;
use MiniPaviService\Controller\Response\ChangePage;
use MiniPaviService\Core\Routing\RouterBuilder;
use MiniPaviService\Gateway\GatewayRequest;
use MiniPaviService\Http\Dispatch\QueryParameterEquals;
use MiniPaviService\Http\HandlerWiring;
use MiniPaviService\Http\KernelBuilder;
use MiniPaviService\Http\KeyContextSigning;
use MiniPaviService\Http\NoContextSigning;
use MiniPaviService\Http\PhpHeaderSender;
use MiniPaviService\Http\ServiceClient;
use MiniPaviService\Http\ServiceWiring;
use MiniPaviService\Http\Url\RequestUrl;
use MiniPaviService\Http\Url\ServiceUrl;
use MiniPaviService\Http\WiredService;
use MiniPaviService\InvalidValueException;
use MiniPaviService\Message\MessagesXmlParser;
use MiniPaviService\Minitel\ConnectionCode;
use MiniPaviService\Tests\Support\Http\HomeKernels;
use MiniPaviService\Tests\Support\Http\MemoryClient;
use MiniPaviService\Tests\Support\Http\MemoryLogger;
use MiniPaviService\Tests\Support\Service\CallbackController;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;

/**
 * The options the Kernel built runs with: the font of the HTML view, the request's URL, and
 * the page changes a request allows. Served in separate processes (HomeKernels::serve())
 */
#[CoversClass(HandlerWiring::class)]
#[CoversClass(KernelBuilder::class)]
#[CoversClass(KeyContextSigning::class)]
#[CoversClass(NoContextSigning::class)]
#[CoversClass(PhpHeaderSender::class)]
#[CoversClass(ServiceWiring::class)]
#[CoversClass(WiredService::class)]
final class KernelBuilderOptionsTest extends TestCase
{
    private KernelBuilder $builder;

    protected function setUp(): void
    {
        $this->builder = HomeKernels::builder();
    }

    #[RunInSeparateProcess]
    public function testTheFontGivenReplacesTheBrowsersClient(): void
    {
        $replaced = new MemoryClient(new GatewayRequest(ConnectionCode::Connect));

        $html = HomeKernels::serve(
            $this->builder
                ->withContextKey('secret')
                ->withClient(new ServiceClient('web', new QueryParameterEquals('web', 'true'), $replaced))
                ->withFont(HtmlFont::MINITEL_FONT),
            query: '',
            path: 'web',
        );

        self::assertSame([], $replaced->responded);
        self::assertStringContainsString('<title>http://example.org/Svc/index.php', $html);
    }

    #[RunInSeparateProcess]
    public function testComputesTheUrlsWithTheRequestUrl(): void
    {
        $html = HomeKernels::serve(
            $this->builder
                ->withContextKey('secret')
                ->withRequestUrl(new RequestUrl(new ServiceUrl('https://minitel.example.org'))),
            query: '',
            path: 'web',
        );

        self::assertStringContainsString('<title>https://minitel.example.org/Svc/index.php', $html);
    }

    #[RunInSeparateProcess]
    public function testTheServiceAllowsTheMaxPageChangesGiven(): void
    {
        // home goes to itself, endlessly
        $routes = new RouterBuilder('home');
        $routes->addRoute(
            'home',
            new CallbackController(NoParameters::class, static fn(Request $request) => new ChangePage('home')),
        );
        $logger = new MemoryLogger();

        HomeKernels::serve(
            KernelBuilder::for($routes->build(), (new MessagesXmlParser())->defaults())
                ->withLogger($logger)
                ->withContextKey('secret')
                ->withMaxPageChanges(2),
            query: '',
            path: 'web',
        );

        self::assertContains(
            [
                'Error serving the request',
                'Too many page changes in one request (more than 2): home → home → home → home',
            ],
            array_map(static fn(array $record): array => [
                $record[1],
                ($record[2]['exception'] ?? null) instanceof \Throwable ? $record[2]['exception']->getMessage() : null,
            ], $logger->records),
        );
    }

    #[RunInSeparateProcess]
    public function testTheHtmlClientServesTheMinitelFontAtItsOwnUrl(): void
    {
        $font = HomeKernels::serve($this->builder->withContextKey('secret'), query: '', path: 'fonts/Minitel.ttf');

        self::assertSame(200, http_response_code());
        self::assertSame(file_get_contents(HtmlFont::MINITEL_FONT), $font);
    }

    /**
     * As PHP's built-in server (php -S) gives it, with or without a router script: the path
     * after the script, as PATH_INFO, and in PHP_SELF
     */
    #[RunInSeparateProcess]
    public function testTheHtmlClientServesItsFontAsAPathAfterTheScript(): void
    {
        $font = HomeKernels::serve(
            $this->builder->withContextKey('secret'),
            query: '',
            path: 'fonts/Minitel.ttf',
            server: [
                'PHP_SELF' => '/Svc/index.php/fonts/Minitel.ttf',
                'PATH_INFO' => '/fonts/Minitel.ttf',
            ],
        );

        self::assertSame(200, http_response_code());
        self::assertSame(file_get_contents(HtmlFont::MINITEL_FONT), $font);
    }

    /**
     * A page asked for at a path after the script, as php -S gives it: its font's URL is the
     * one served, next to the script (testTheHtmlClientServesItsFontAsAPathAfterTheScript())
     */
    #[RunInSeparateProcess]
    public function testTheHtmlClientsPageAskedAsAPathAfterTheScriptLinksTheFontServed(): void
    {
        $html = HomeKernels::serve($this->builder->withContextKey('secret'), query: '', path: 'web', server: [
            'PHP_SELF' => '/Svc/index.php/web',
            'PATH_INFO' => '/web',
        ]);

        self::assertStringContainsString('src: url("http://example.org/Svc/fonts/Minitel.ttf")', $html);
    }

    #[RunInSeparateProcess]
    public function testTheHtmlClientsPageLinksItsFontRatherThanEmbeddingIt(): void
    {
        $html = HomeKernels::serve($this->builder->withContextKey('secret'), query: '', path: 'web');

        self::assertStringContainsString('src: url("http://example.org/Svc/fonts/Minitel.ttf")', $html);
        self::assertStringNotContainsString('base64,', $html);
    }

    #[RunInSeparateProcess]
    public function testTheHtmlClientServesTheFontGiven(): void
    {
        // Served as it is: any bytes do
        $font = tempnam(sys_get_temp_dir(), prefix: 'font');
        if ($font === false) {
            self::fail('No temporary file');
        }
        file_put_contents($font, data: 'not the Minitel font');

        try {
            $served = HomeKernels::serve(
                $this->builder->withContextKey('secret')->withFont($font),
                query: '',
                path: 'fonts/Minitel.ttf',
            );
        } finally {
            unlink($font);
        }

        self::assertSame('not the Minitel font', $served);
    }

    public function testAFontThatCantBeReadIsRefusedWhenGiven(): void
    {
        $this->expectException(InvalidValueException::class);
        $this->expectExceptionMessage('Font file not found: /missing.ttf');

        $this->builder->withFont('/missing.ttf');
    }

    public function testAFolderIsRefusedAsFont(): void
    {
        $this->expectException(InvalidValueException::class);
        $this->expectExceptionMessage('Font file not found: ' . __DIR__);

        $this->builder->withFont(__DIR__);
    }
}
