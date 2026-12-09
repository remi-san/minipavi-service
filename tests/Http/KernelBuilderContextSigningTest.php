<?php

declare(strict_types=1);

namespace MiniPaviService\Tests\Http;

use MiniPaviService\Core\Context\Signing\HmacContextSigner;
use MiniPaviService\Core\Context\Signing\SystemClock;
use MiniPaviService\Core\Context\Signing\UnsignedContext;
use MiniPaviService\Gateway\GatewayRequest;
use MiniPaviService\Http\HandlerWiring;
use MiniPaviService\Http\KernelBuilder;
use MiniPaviService\Http\KeyContextSigning;
use MiniPaviService\Http\NoContextSigning;
use MiniPaviService\Http\PhpHeaderSender;
use MiniPaviService\Http\ServiceWiring;
use MiniPaviService\Http\WiredService;
use MiniPaviService\Minitel\ConnectionCode;
use MiniPaviService\Tests\Support\Http\HomeKernels;
use MiniPaviService\Tests\Support\Http\MemoryLogger;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;
use Psr\Log\LogLevel;

/**
 * How the context is signed: with the key given, or not signed when the service says so, the
 * last one given winning, and building with neither a mistake. Served in separate processes
 * (HomeKernels::serve())
 */
#[CoversClass(HandlerWiring::class)]
#[CoversClass(KernelBuilder::class)]
#[CoversClass(KeyContextSigning::class)]
#[CoversClass(NoContextSigning::class)]
#[CoversClass(PhpHeaderSender::class)]
#[CoversClass(ServiceWiring::class)]
#[CoversClass(WiredService::class)]
final class KernelBuilderContextSigningTest extends TestCase
{
    private KernelBuilder $builder;

    protected function setUp(): void
    {
        $this->builder = HomeKernels::builder();
    }

    public function testTheWiredServiceSignsWithTheFallbackSignerWithoutAKey(): void
    {
        // As ServiceTester runs it, without HTTP
        $wired = $this->builder->wiredService(new UnsignedContext());

        self::assertSame(
            HomeKernels::HOME_CONTEXT,
            $wired->service->handle(new GatewayRequest(ConnectionCode::Connect))?->context,
        );
    }

    public function testTheWiredServiceSignsWithTheKeyGiven(): void
    {
        $wired = $this->builder->withContextKey('secret')->wiredService(new UnsignedContext());

        $context = $wired->service->handle(new GatewayRequest(ConnectionCode::Connect))->context ?? '';
        self::assertSame(
            HomeKernels::HOME_CONTEXT,
            (new HmacContextSigner(new SystemClock(), 'secret'))->verify($context),
        );
        // Its serializer reads the context back
        self::assertSame('home', $wired->serializer->unserialize($context)->route());
    }

    public function testBuildingWithoutAKeyIsAMistake(): void
    {
        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage(
            'No key signing the context: give one (withContextKey()), or say it is not signed (withUnsignedContext())',
        );

        $this->builder->build();
    }

    public function testAnEmptyKeyIsNoKey(): void
    {
        $this->expectException(\LogicException::class);

        $this->builder->withUnsignedContext()->withContextKey('')->build();
    }

    #[RunInSeparateProcess]
    public function testAnUnsignedContextIsLoggedWithAWarning(): void
    {
        $logger = new MemoryLogger();

        $html = HomeKernels::serve($this->builder->withLogger($logger)->withUnsignedContext(), query: '', path: 'web');

        self::assertStringContainsString('value="' . htmlspecialchars(HomeKernels::HOME_CONTEXT) . '"', $html);
        self::assertSame([LogLevel::WARNING, 'The context is not signed: it can be forged'], [
            $logger->records[0][0],
            $logger->records[0][1],
        ]);
        // Every part logs to it: the Dispatcher, the Service
        self::assertContains([LogLevel::INFO, 'Connection', ['fctn' => 'CNX']], $logger->records);
    }

    #[RunInSeparateProcess]
    public function testTheKeyGivenAfterAnUnsignedContextSignsIt(): void
    {
        $html = HomeKernels::serve(
            $this->builder->withUnsignedContext()->withContextKey('secret'),
            query: '',
            path: 'web',
        );

        $context = [];
        preg_match('#name="context" value="([^"]*)"#', $html, $context);
        self::assertSame(
            HomeKernels::HOME_CONTEXT,
            (new HmacContextSigner(new SystemClock(), 'secret'))->verify(html_entity_decode($context[1] ?? '')),
        );
    }

    #[RunInSeparateProcess]
    public function testAnUnsignedContextAfterTheKeyIsNotSigned(): void
    {
        $html = HomeKernels::serve(
            $this->builder->withContextKey('secret')->withUnsignedContext(),
            query: '',
            path: 'web',
        );

        self::assertStringContainsString('value="' . htmlspecialchars(HomeKernels::HOME_CONTEXT) . '"', $html);
    }

    #[RunInSeparateProcess]
    public function testDoesNotWarnWithAKey(): void
    {
        $logger = new MemoryLogger();

        // With the service's URL given, which doesn't warn either
        HomeKernels::serve(
            HomeKernels::builderWithNothingGiven()
                ->withServiceUrl('https://minitel.example.org')
                ->withLogger($logger)
                ->withContextKey('secret'),
            query: '',
            path: 'web',
        );

        self::assertSame(
            [],
            array_filter($logger->records, static fn(array $record) => $record[0] === LogLevel::WARNING),
        );
    }
}
