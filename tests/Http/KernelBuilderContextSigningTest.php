<?php

declare(strict_types=1);

namespace MiniPaviService\Tests\Http;

use MiniPaviService\Core\Context\Signing\ExpiredContextException;
use MiniPaviService\Core\Context\Signing\HmacContextSigner;
use MiniPaviService\Core\Context\Signing\SystemClock;
use MiniPaviService\Core\Context\Signing\UnsignedContext;
use MiniPaviService\Gateway\GatewayRequest;
use MiniPaviService\Http\CombinedLogger;
use MiniPaviService\Http\HandlerWiring;
use MiniPaviService\Http\KernelBuilder;
use MiniPaviService\Http\KeyContextSigning;
use MiniPaviService\Http\NoContextSigning;
use MiniPaviService\Http\PhpHeaderSender;
use MiniPaviService\Http\ServiceWiring;
use MiniPaviService\Http\WiredService;
use MiniPaviService\InvalidValueException;
use MiniPaviService\Minitel\ConnectionCode;
use MiniPaviService\Tests\Support\Context\FixedClock;
use MiniPaviService\Tests\Support\Http\HomeKernels;
use MiniPaviService\Tests\Support\Http\MemoryLogger;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;
use Psr\Log\LogLevel;
use Psr\Log\NullLogger;

/**
 * How the context is signed: with the key given, or not signed when the service says so, the
 * last one given winning, and building with neither a mistake. Served in separate processes
 * (HomeKernels::serve())
 */
#[CoversClass(CombinedLogger::class)]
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
        $wired = $this->builder->wiredService(new UnsignedContext(), new NullLogger());

        self::assertSame(
            HomeKernels::HOME_CONTEXT,
            $wired->service->handle(new GatewayRequest(ConnectionCode::Connect))?->context,
        );
    }

    public function testTheWiredServiceLogsToTheBuildersLoggerAndToTheErrorLogger(): void
    {
        $builderLogger = new MemoryLogger();
        $errorLogger = new MemoryLogger();

        $this
            ->builder->withLogger($builderLogger)->wiredService(new UnsignedContext(), $errorLogger)
            ->service->handle(new GatewayRequest(ConnectionCode::Connect));

        self::assertContains([LogLevel::INFO, 'Connection', ['fctn' => 'CNX']], $builderLogger->records);
        self::assertSame($builderLogger->records, $errorLogger->records);
    }

    public function testTheBuiltServiceSignsWithTheKeyGiven(): void
    {
        $wired = $this->builder->withContextKey('secret')->buildService();

        $context = $wired->service->handle(new GatewayRequest(ConnectionCode::Connect))->context ?? '';
        self::assertSame(
            HomeKernels::HOME_CONTEXT,
            (new HmacContextSigner(new SystemClock(), 'secret'))->verify($context),
        );
        // Its serializer reads the context back
        self::assertSame('home', $wired->serializer->unserialize($context)->route());
    }

    public function testTheBuiltServiceNeedsNoUrlOfTheService(): void
    {
        $wired = HomeKernels::builderWithNothingGiven()->withUnsignedContext()->buildService();

        self::assertSame(
            HomeKernels::HOME_CONTEXT,
            $wired->service->handle(new GatewayRequest(ConnectionCode::Connect))?->context,
        );
    }

    public function testBuildingTheServiceWithoutAKeyIsAMistake(): void
    {
        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage(
            'No key signing the context: give one (withContextKey()), or say it is not signed (withUnsignedContext())',
        );

        $this->builder->buildService();
    }

    public function testTheBuiltServiceLogsToTheBuildersLogger(): void
    {
        $logger = new MemoryLogger();

        $this
            ->builder->withLogger($logger)->withUnsignedContext()->buildService()
            ->service->handle(new GatewayRequest(ConnectionCode::Connect));

        self::assertContains([LogLevel::INFO, 'Connection', ['fctn' => 'CNX']], $logger->records);
    }

    public function testASignedContextLivesFourHoursByDefault(): void
    {
        $context = $this->signedContext($this->builder->withContextKey('secret'));

        // A minute before 4 hours, then a minute after
        $before = new FixedClock(time() + (4 * 60 * 60) - 60);
        self::assertSame(HomeKernels::HOME_CONTEXT, (new HmacContextSigner($before, 'secret'))->verify($context));
        $this->expectException(ExpiredContextException::class);
        (new HmacContextSigner(new FixedClock(time() + (4 * 60 * 60) + 60), 'secret'))->verify($context);
    }

    /**
     * @return iterable<string, array{KernelBuilder}>
     */
    public static function withALifetimeOfAMinute(): iterable
    {
        yield 'given before the key' => [HomeKernels::builder()->withContextLifetime(60)->withContextKey('secret')];
        yield 'given after the key' => [HomeKernels::builder()->withContextKey('secret')->withContextLifetime(60)];
    }

    #[DataProvider('withALifetimeOfAMinute')]
    public function testASignedContextIsValidWithinTheLifetimeGiven(KernelBuilder $builder): void
    {
        $context = $this->signedContext($builder);

        self::assertSame(
            HomeKernels::HOME_CONTEXT,
            (new HmacContextSigner(new SystemClock(), 'secret'))->verify($context),
        );
    }

    #[DataProvider('withALifetimeOfAMinute')]
    public function testASignedContextExpiresAfterTheLifetimeGiven(KernelBuilder $builder): void
    {
        $context = $this->signedContext($builder);

        $this->expectException(ExpiredContextException::class);

        (new HmacContextSigner(new FixedClock(time() + 120), 'secret'))->verify($context);
    }

    public function testBuildingWithAKeyAndALifetimeUnderASecondIsAMistake(): void
    {
        $this->expectException(InvalidValueException::class);
        $this->expectExceptionMessage("The context's lifetime is not between 1 and 31622400 seconds: 0");

        $this->builder->withContextKey('secret')->withContextLifetime(0)->build();
    }

    public function testAnUnsignedContextHasNoLifetime(): void
    {
        $wired = $this->builder->withUnsignedContext()->withContextLifetime(0)->buildService();

        self::assertSame(
            HomeKernels::HOME_CONTEXT,
            $wired->service->handle(new GatewayRequest(ConnectionCode::Connect))?->context,
        );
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

    /**
     * The context of a connection to the service builder wires, signed
     */
    private function signedContext(KernelBuilder $builder): string
    {
        return $builder->buildService()->service->handle(new GatewayRequest(ConnectionCode::Connect))->context ?? '';
    }
}
