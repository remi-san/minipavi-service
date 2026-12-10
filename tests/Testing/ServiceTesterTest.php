<?php

declare(strict_types=1);

namespace MiniPaviService\Tests\Testing;

use MiniPaviService\Controller\ControllerState;
use MiniPaviService\Controller\Parameters\NoParameters;
use MiniPaviService\Controller\Request;
use MiniPaviService\Controller\Response;
use MiniPaviService\Controller\Response\ChangePage;
use MiniPaviService\Controller\Response\DisplayPage;
use MiniPaviService\Controller\Response\RunCommand;
use MiniPaviService\Core\Context\Signing\HmacContextSigner;
use MiniPaviService\Core\Context\Signing\SystemClock;
use MiniPaviService\Core\Routing\RouterBuilder;
use MiniPaviService\Http\KernelBuilder;
use MiniPaviService\Message\MessagesXmlParser;
use MiniPaviService\Minitel\FunctionKey;
use MiniPaviService\Minitel\Position;
use MiniPaviService\Minitel\Terminal;
use MiniPaviService\Testing\ServiceTester;
use MiniPaviService\Tests\Support\Http\MemoryLogger;
use MiniPaviService\Tests\Support\Service\CallbackController;
use MiniPaviService\Tests\Support\Service\ContextlessCommand;
use MiniPaviService\Vdt\Vdt;
use PHPUnit\Framework\AssertionFailedError;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\AbstractLogger;
use Psr\Log\LogLevel;

#[CoversClass(ServiceTester::class)]
final class ServiceTesterTest extends TestCase
{
    private KernelBuilder $builder;

    private ServiceTester $tester;

    /** @var list<Request<ControllerState, NoParameters>> requests the controllers ran on */
    private array $requests = [];

    protected function setUp(): void
    {
        // menu: a code, Envoi goes to the directory ("2") or to another service ("ext"), or fails
        // ("fail");
        // directory: Suite on its only page shows a message on line 0, Envoi with "ext" goes to
        // another service, with "quiet" sends no context
        $routes = new RouterBuilder('menu');
        $routes->addRoute('menu', $this->controller(static fn(Request $request) => match ($request->contentAsString()) {
            '2' => new ChangePage('directory'),
            'fail' => throw new \DomainException('Failing'),
            'ext' => RunCommand::connectTo('https://example.org/', Vdt::line0('Connexion…')),
            default => new DisplayPage(Vdt::join(
                Vdt::clearScreen(),
                Vdt::position(new Position(row: 1)),
                Vdt::text('MENU'),
            )),
        }));
        $routes->addRoute('directory', $this->controller(static fn(Request $request) => match (true) {
            $request->functionKey() === FunctionKey::Next => new DisplayPage(Vdt::line0('Dernière page')),
            $request->contentAsString() === 'ext' => RunCommand::connectTo('https://example.org/'),
            $request->contentAsString() === 'quiet' => new RunCommand(new Vdt(), new ContextlessCommand(), null),
            default => new DisplayPage(Vdt::join(
                Vdt::clearScreen(),
                Vdt::position(new Position(row: 2)),
                Vdt::text('Annuaire'),
            )),
        }));
        $router = $routes->build();

        $this->builder = KernelBuilder::for($router, (new MessagesXmlParser())->defaults())->withUnsignedContext();
        $this->tester = ServiceTester::for($this->builder, new Terminal('192.0.2.1', 'websocket', 'Cv5'));
    }

    public function testScriptsASessionKeepingTheContext(): void
    {
        $this->tester
            ->connect()
            ->assertRoute('menu')
            ->assertScreenContains('MENU')
            ->type('2')
            ->press(FunctionKey::Send)
            ->assertRoute('directory')
            ->assertScreenContains('Annuaire')
            ->assertScreenNotContains('MENU')
            ->assertLineContains(2, text: 'Annuaire');

        self::assertSame(['2'], $this->requests[1]->content);
        self::assertEquals(new Terminal('192.0.2.1', 'websocket', 'Cv5'), $this->requests[1]->terminal);
    }

    public function testScreenKeepsWhatResponsesDontClear(): void
    {
        $this->tester
            ->connect()
            ->type('2')
            ->press(FunctionKey::Send)
            ->press(FunctionKey::Next)
            ->assertLine0('Dernière page')
            // The page drawn before is still there
            ->assertScreenContains('Annuaire');
    }

    public function testTypedTextIsOnlyForTheNextKey(): void
    {
        $this->tester->connect()->type(...['a', 'b'])->press(FunctionKey::Send)->press(FunctionKey::Send);

        self::assertSame(['a', 'b'], $this->requests[1]->content);
        self::assertSame([], $this->requests[2]->content);
    }

    public function testConnectForgetsWhatWasTyped(): void
    {
        $this->tester->connect()->type('2')->connect()->press(FunctionKey::Send);

        self::assertSame([], $this->requests[2]->content);
    }

    public function testTypedLinesAreAListWhateverTheirKeys(): void
    {
        $this->tester->connect()->type(...['first' => 'a', 'second' => 'b'])->press(FunctionKey::Send);

        self::assertSame(['a', 'b'], $this->requests[1]->content);
    }

    public function testFailsWhenTheScreenShowsWhatItShouldnt(): void
    {
        try {
            $this->tester->connect()->assertScreenNotContains('MENU');
        } catch (AssertionFailedError $e) {
            self::assertStringStartsWith("The screen shows \"MENU\". Screen:\n", $e->getMessage());

            return;
        }
        self::fail('The assertion passed');
    }

    public function testFailsWhenTheRowDoesntShowTheText(): void
    {
        try {
            $this->tester->connect()->assertLineContains(2, text: 'MENU');
        } catch (AssertionFailedError $e) {
            self::assertStringStartsWith("Row 2 doesn't show \"MENU\". Screen:\n", $e->getMessage());

            return;
        }
        self::fail('The assertion passed');
    }

    public function testGivesTheContextTheServiceWillRestore(): void
    {
        $context = $this->tester->connect()->type('2')->press(FunctionKey::Send)->context();

        self::assertSame('directory', $context->route());
        self::assertSame(ControllerState::ReadInput, $context->state());
    }

    public function testSendsTheContextKeptWhenAResponseHasNone(): void
    {
        // A command sending no context: the gateway keeps the one it had
        $this->tester
            ->connect()
            ->type('2')
            ->press(FunctionKey::Send)
            ->type('quiet')
            ->press(FunctionKey::Send);
        self::assertSame('', $this->tester->response()->context);

        // The key goes to the directory, with its context
        $this->tester->press(FunctionKey::Next)->assertLine0('Dernière page');
    }

    public function testGivesTheContextKeptWhenAResponseHasNone(): void
    {
        $context = $this->tester
            ->connect()
            ->type('2')
            ->press(FunctionKey::Send)
            ->type('quiet')
            ->press(FunctionKey::Send)
            ->context();

        self::assertSame('directory', $context->route());
        self::assertSame(ControllerState::ReadInput, $context->state());
    }

    /**
     * As the gateway sends it to the other service: the response's context, which replaces
     * the one it kept (GatewayResponse::contextKept())
     */
    public function testAnotherServiceGetsNothingOfTheSession(): void
    {
        $context = $this->tester
            ->connect()
            ->type('2')
            ->press(FunctionKey::Send)
            ->type('ext')
            ->press(FunctionKey::Send)
            ->context();

        // A new session's: at the default route, keeping nothing of the directory
        self::assertSame('menu', $context->route());
        self::assertSame([], $context->kept());
    }

    public function testConnectStartsANewSession(): void
    {
        $this->tester
            ->connect()
            ->type('2')
            ->press(FunctionKey::Send)
            ->connect()
            ->assertRoute('menu')
            ->assertScreenNotContains('Annuaire');
    }

    public function testAssertsTheUserIsSentToAnotherService(): void
    {
        $this->tester->connect()->type('ext')->press(FunctionKey::Send)->assertConnectsTo('https://example.org/');
    }

    public function testFailsWhenTheUserIsSentToAnotherService(): void
    {
        $this->tester->connect()->type('ext')->press(FunctionKey::Send);

        try {
            $this->tester->assertConnectsTo('https://example.org/other');
        } catch (AssertionFailedError $e) {
            self::assertStringContainsString('Not connected at once to the expected service', $e->getMessage());

            return;
        }
        self::fail('The assertion passed');
    }

    public function testFailsWhenTheUserStaysInTheService(): void
    {
        $this->expectException(AssertionFailedError::class);

        $this->tester->connect()->assertConnectsTo('https://example.org/');
    }

    public function testDisconnectGetsNoResponse(): void
    {
        // Fails if the service responds to it
        $this->tester->connect()->disconnect();
    }

    public function testDisconnectsWithoutASession(): void
    {
        // Before any response, there is no context to send
        $this->tester->disconnect();
    }

    public function testFailureShowsTheScreen(): void
    {
        try {
            $this->tester->connect()->assertScreenContains('Annuaire');
        } catch (AssertionFailedError $e) {
            // The message, then the screen without its final newline, then PHPUnit's
            $preview = $this->tester->screen()->preview();
            self::assertStringEndsWith("\n", $preview);
            self::assertStringStartsWith(
                "The screen doesn't show \"Annuaire\". Screen:\n"
                . substr($preview, offset: 0, length: -1)
                . "\nFailed asserting that ",
                $e->getMessage(),
            );
            self::assertStringContainsString(' 1|MENU' . str_repeat(' ', times: 36) . '|', $e->getMessage());

            return;
        }
        self::fail('The assertion passed');
    }

    public function testFailsOnTheWrongRoute(): void
    {
        $this->expectException(AssertionFailedError::class);

        $this->tester->connect()->assertRoute('directory');
    }

    public function testNoResponseIsAnError(): void
    {
        // The controller fails, and the error message too: the service can't respond
        $router = (new RouterBuilder('menu'))
            ->addRoute('menu', $this->controller(static fn() => throw new \RuntimeException('Failing')))
            ->build();
        $tester = ServiceTester::for(
            KernelBuilder::for($router, (new MessagesXmlParser())
                ->defaults()
                ->with(['error' => 'Erreur {{missing}}']))->withUnsignedContext(),
        );

        try {
            $tester->expectError()->connect();
        } catch (\LogicException $e) {
            self::assertSame('No response to CNX', $e->getMessage());

            return;
        }
        self::fail('A connection without response was taken for one');
    }

    public function testRunsTheServiceWithTheContextKeyOfTheKernel(): void
    {
        $tester = ServiceTester::for($this->builder->withContextKey('secret'))->connect();

        self::assertSame(
            '{"route":"menu","states":{"menu":"read-input"},"parameters":{"menu":{}}}',
            (new HmacContextSigner(new SystemClock(), 'secret'))->verify($tester->response()->context),
        );
        $tester->type('2')->press(FunctionKey::Send)->assertRoute('directory');
    }

    public function testRunsTheServiceWithAnUnsignedContext(): void
    {
        self::assertSame(
            '{"route":"menu","states":{"menu":"read-input"},"parameters":{"menu":{}}}',
            ServiceTester::for($this->builder)->connect()->response()->context,
        );
    }

    public function testTestingWithoutAKeyIsAMistake(): void
    {
        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage(
            'No key signing the context: give one (withContextKey()), or say it is not signed (withUnsignedContext())',
        );

        ServiceTester::for(KernelBuilder::for(
            (new RouterBuilder('menu'))
                ->addRoute('menu', $this->controller(static fn() => throw new \RuntimeException('Not run')))
                ->build(),
            (new MessagesXmlParser())->defaults(),
        ));
    }

    public function testRunsTheServiceWithTheMaxPageChangesOfTheKernel(): void
    {
        // The menu's "2" changes page once: an error when none is allowed
        ServiceTester::for($this->builder->withMaxPageChanges(0))
            ->connect()
            ->expectError(\LogicException::class)
            ->type('2')
            ->press(FunctionKey::Send)
            ->assertLine0('Erreur ! Sommaire pour revenir')
            ->assertScreenNotContains('Annuaire');
    }

    public function testRunsTheServiceWithTheLoggerOfTheKernel(): void
    {
        $logger = new MemoryLogger();

        ServiceTester::for($this->builder->withLogger($logger))->connect();

        self::assertContains([LogLevel::INFO, 'Connection', ['fctn' => 'CNX']], $logger->records);
    }

    public function testRethrowsTheExceptionTheServiceFailedWith(): void
    {
        $this->tester->connect()->type('fail');

        $this->expectException(\DomainException::class);
        $this->expectExceptionMessage('Failing');

        $this->tester->press(FunctionKey::Send);
    }

    public function testRethrowsTheExceptionAConnectionFailedWith(): void
    {
        $router = (new RouterBuilder('menu'))
            ->addRoute('menu', $this->controller(static fn() => throw new \DomainException('Failing')))
            ->build();
        $tester = ServiceTester::for(
            KernelBuilder::for($router, (new MessagesXmlParser())->defaults())->withUnsignedContext(),
        );

        $this->expectException(\DomainException::class);
        $this->expectExceptionMessage('Failing');

        $tester->connect();
    }

    public function testRethrowsTheExceptionADisconnectionFailedWith(): void
    {
        // The service's logger fails on the disconnection, which the service responds to
        $logger = new class extends AbstractLogger {
            /**
             * @param array<mixed> $context
             */
            public function log($level, string|\Stringable $message, array $context = []): void
            {
                if ((string) $message === 'Disconnection') {
                    throw new \DomainException('Failing');
                }
            }
        };

        $this->expectException(\DomainException::class);
        $this->expectExceptionMessage('Failing');

        ServiceTester::for($this->builder->withLogger($logger))->connect()->disconnect();
    }

    public function testExpectsADisconnectionToFail(): void
    {
        // The service's logger fails on the disconnection, which the service responds to
        $logger = new class extends AbstractLogger {
            /**
             * @param array<mixed> $context
             */
            public function log($level, string|\Stringable $message, array $context = []): void
            {
                if ((string) $message === 'Disconnection') {
                    throw new \DomainException('Failing');
                }
            }
        };

        ServiceTester::for($this->builder->withLogger($logger))
            ->connect()
            ->expectError(\DomainException::class)
            ->disconnect();
    }

    public function testAnExpectedErrorShowsTheErrorMessage(): void
    {
        $this->tester
            ->connect()
            ->expectError(\DomainException::class)
            ->type('fail')
            ->press(FunctionKey::Send)
            ->assertLine0('Erreur ! Sommaire pour revenir')
            ->type('2')
            ->press(FunctionKey::Send)
            ->assertRoute('directory');
    }

    public function testExpectsAnyErrorByDefault(): void
    {
        $this->tester
            ->connect()
            ->expectError()
            ->type('fail')
            ->press(FunctionKey::Send)
            ->assertLine0('Erreur ! Sommaire pour revenir');
    }

    public function testExpectsAnErrorForTheNextActionOnly(): void
    {
        $this->tester
            ->connect()
            ->expectError()
            ->type('fail')
            ->press(FunctionKey::Send)
            ->type('fail');

        $this->expectException(\DomainException::class);

        $this->tester->press(FunctionKey::Send);
    }

    public function testFailsWhenTheExpectedErrorDoesntHappen(): void
    {
        try {
            $this->tester->expectError()->connect();
        } catch (AssertionFailedError $e) {
            self::assertStringStartsWith(
                'The service did not fail, though an error was expected (expectError())',
                $e->getMessage(),
            );

            return;
        }
        self::fail('The assertion passed');
    }

    public function testFailsWhenTheServiceFailsWithAnotherError(): void
    {
        $this->tester
            ->connect()
            ->expectError(\RuntimeException::class)
            ->type('fail');

        try {
            $this->tester->press(FunctionKey::Send);
        } catch (AssertionFailedError $e) {
            self::assertStringStartsWith(
                'The service failed with another error than expected (expectError()): Failing',
                $e->getMessage(),
            );

            return;
        }
        self::fail('The assertion passed');
    }

    public function testTheLoggerOfTheKernelKeepsReceivingTheErrors(): void
    {
        $logger = new MemoryLogger();

        ServiceTester::for($this->builder->withLogger($logger))
            ->connect()
            ->expectError()
            ->type('fail')
            ->press(FunctionKey::Send);

        self::assertCount(1, array_filter(
            $logger->records,
            static fn(array $record) => (
                $record[0] === LogLevel::ERROR
                && ($record[2]['exception'] ?? null) instanceof \DomainException
            ),
        ));
    }

    public function testKeyBeforeConnectingIsAnError(): void
    {
        $this->expectException(\LogicException::class);

        $this->tester->press(FunctionKey::Send);
    }

    /**
     * Controller without parameters, recording the requests it runs on, in $this->requests
     *
     * @param \Closure(Request<ControllerState, NoParameters>): Response<ControllerState> $run
     *
     * @return CallbackController<NoParameters>
     */
    private function controller(\Closure $run): CallbackController
    {
        return new CallbackController(
            NoParameters::class,
            /**
             * @param Request<ControllerState, NoParameters> $request
             *
             * @return Response<ControllerState>
             */
            function (Request $request) use ($run): Response {
                $this->requests[] = $request;

                return $run($request);
            },
        );
    }
}
