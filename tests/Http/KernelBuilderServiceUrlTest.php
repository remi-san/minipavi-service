<?php

declare(strict_types=1);

namespace MiniPaviService\Tests\Http;

use MiniPaviService\Http\GivenServiceUrl;
use MiniPaviService\Http\HandlerWiring;
use MiniPaviService\Http\KernelBuilder;
use MiniPaviService\Http\KeyContextSigning;
use MiniPaviService\Http\PhpHeaderSender;
use MiniPaviService\Http\ServiceUrlFromRequest;
use MiniPaviService\Http\ServiceWiring;
use MiniPaviService\Http\Url\RequestOrigin;
use MiniPaviService\Http\Url\ServiceUrl;
use MiniPaviService\Http\WiredService;
use MiniPaviService\InvalidValueException;
use MiniPaviService\Tests\Support\Http\HomeKernels;
use MiniPaviService\Tests\Support\Http\MemoryLogger;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;
use Psr\Log\LogLevel;

/**
 * Where the scheme and host of the service's URLs come from: the service's URL given, or the
 * request when the service says so, the last one given winning, and building with neither a
 * mistake; the request's logged with a warning. The HTML client's page shows the service's URL (the gateway's next URL) as its
 * title. Served in separate processes (HomeKernels::serve())
 */
#[CoversClass(GivenServiceUrl::class)]
#[CoversClass(HandlerWiring::class)]
#[CoversClass(KernelBuilder::class)]
#[CoversClass(KeyContextSigning::class)]
#[CoversClass(PhpHeaderSender::class)]
#[CoversClass(RequestOrigin::class)]
#[CoversClass(ServiceUrl::class)]
#[CoversClass(ServiceUrlFromRequest::class)]
#[CoversClass(ServiceWiring::class)]
#[CoversClass(WiredService::class)]
final class KernelBuilderServiceUrlTest extends TestCase
{
    private KernelBuilder $builder;

    protected function setUp(): void
    {
        $this->builder = HomeKernels::builderWithNothingGiven()->withContextKey('secret');
    }

    public function testBuildingWithoutTheServiceUrlIsAMistake(): void
    {
        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage(
            'No URL of the service: give it (withServiceUrl()), or say it is taken from the request (withServiceUrlFromRequest())',
        );

        $this->builder->build();
    }

    public function testAnEmptyServiceUrlIsNoUrl(): void
    {
        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('No URL of the service');

        $this->builder->withServiceUrlFromRequest()->withServiceUrl('')->build();
    }

    public function testAServiceUrlThatIsNotASchemeAndHostIsRefusedWhenGiven(): void
    {
        $this->expectException(InvalidValueException::class);
        $this->expectExceptionMessage('SERVICE_URL "minitel.example.org" must be the scheme and host of the service');

        $this->builder->withServiceUrl('minitel.example.org');
    }

    public function testATrustedProxyThatIsNotAnAddressIsRefusedWhenGiven(): void
    {
        $this->expectException(InvalidValueException::class);
        $this->expectExceptionMessage('TRUSTED_PROXIES: "proxy.local" is not an IP address or range');

        $this->builder->withServiceUrlFromRequest('proxy.local');
    }

    #[RunInSeparateProcess]
    public function testTheServiceUrlGivenIsTakenWhateverTheHostAsked(): void
    {
        $html = HomeKernels::serve(
            $this->builder->withServiceUrl('https://minitel.example.org'),
            query: '',
            path: 'web',
            server: ['HTTP_HOST' => 'attacker.example'],
        );

        self::assertStringContainsString('<title>https://minitel.example.org/Svc/index.php', $html);
    }

    #[RunInSeparateProcess]
    public function testTheServiceUrlFromTheRequestIsTheHostAsked(): void
    {
        $html = HomeKernels::serve($this->builder->withServiceUrlFromRequest(), query: '', path: 'web', server: [
            'HTTP_HOST' => 'localhost:8080',
        ]);

        self::assertStringContainsString('<title>http://localhost:8080/Svc/index.php', $html);
    }

    #[RunInSeparateProcess]
    public function testTheServiceUrlFromTheRequestIsHttpsBehindATrustedProxy(): void
    {
        $html = HomeKernels::serve(
            $this->builder->withServiceUrlFromRequest('10.0.0.0/8'),
            query: '',
            path: 'web',
            server: ['REMOTE_ADDR' => '10.0.0.5', 'HTTP_X_FORWARDED_PROTO' => 'https'],
        );

        self::assertStringContainsString('<title>https://example.org/Svc/index.php', $html);
    }

    #[RunInSeparateProcess]
    public function testTheServiceUrlGivenAfterTheRequestsReplacesIt(): void
    {
        $html = HomeKernels::serve(
            $this->builder->withServiceUrlFromRequest()->withServiceUrl('https://minitel.example.org'),
            query: '',
            path: 'web',
        );

        self::assertStringContainsString('<title>https://minitel.example.org/Svc/index.php', $html);
    }

    #[RunInSeparateProcess]
    public function testTheRequestsUrlAfterTheServiceUrlReplacesIt(): void
    {
        $html = HomeKernels::serve(
            $this->builder->withServiceUrl('https://minitel.example.org')->withServiceUrlFromRequest(),
            query: '',
            path: 'web',
        );

        self::assertStringContainsString('<title>http://example.org/Svc/index.php', $html);
    }

    #[RunInSeparateProcess]
    public function testTheServiceUrlFromTheRequestIsLoggedWithAWarning(): void
    {
        $logger = new MemoryLogger();

        HomeKernels::serve($this->builder->withLogger($logger)->withServiceUrlFromRequest(), query: '', path: 'web');

        self::assertSame(
            [[
                LogLevel::WARNING,
                "The service's URL is taken from the request's Host header, which a client can forge: set SERVICE_URL",
            ]],
            self::warnings($logger),
        );
    }

    #[RunInSeparateProcess]
    public function testDoesNotWarnWithTheServiceUrlGiven(): void
    {
        $logger = new MemoryLogger();

        HomeKernels::serve(
            $this->builder->withLogger($logger)->withServiceUrl('https://minitel.example.org'),
            query: '',
            path: 'web',
        );

        self::assertSame([], self::warnings($logger));
    }

    /**
     * The level and message of each warning logged
     *
     * @return list<array{mixed, string}>
     */
    private static function warnings(MemoryLogger $logger): array
    {
        return array_values(array_map(
            static fn(array $record): array => [$record[0], $record[1]],
            array_filter($logger->records, static fn(array $record): bool => $record[0] === LogLevel::WARNING),
        ));
    }
}
