<?php

declare(strict_types=1);

namespace MiniPaviService\Testing;

use MiniPaviService\Core\Context\Context;
use MiniPaviService\Core\Context\ContextSerializer;
use MiniPaviService\Core\Service;
use MiniPaviService\Gateway\Command\CallMode;
use MiniPaviService\Gateway\Command\ServiceCallCommand;
use MiniPaviService\Gateway\GatewayRequest;
use MiniPaviService\Gateway\GatewayResponse;
use MiniPaviService\Http\KernelBuilder;
use MiniPaviService\InvalidValueException;
use MiniPaviService\Message\MessagesException;
use MiniPaviService\Minitel\ConnectionCode;
use MiniPaviService\Minitel\FunctionKey;
use MiniPaviService\Minitel\Terminal;
use MiniPaviService\Vdt\Screen\Screen;
use MiniPaviService\Vdt\Vdt;
use PHPUnit\Framework\Assert;

/**
 * Scripts a session of a user against a service, without the gateway, for functional tests
 * (PHPUnit): it runs the service on requests built in memory, plays the responses on a
 * simulated Screen, and gives the context of each response back with the next request, as the
 * gateway does: it keeps the one before when a response has none
 * (GatewayResponse::contextKept()). The service is the one its KernelBuilder builds
 * (KernelBuilder::buildService()), as its Kernel runs it.
 *
 *     $tester = ServiceTester::for(KernelBuilder::for($router, $messages)->withUnsignedContext());
 *     $tester->connect()->assertScreenContains('BIENVENUE')
 *         ->type('2')->press(FunctionKey::Send)->assertRoute('games')
 *         ->press(FunctionKey::Next)->assertLine0('Dernière page');
 *
 * Assertions fail with the screen as text, to see what the user would. An action (connect(),
 * press(), disconnect()) during which the service fails rethrows the exception it logged
 * (ErrorRecorder), rather than leaving the test to find its error message on the screen,
 * unless the test expects it (expectError()).
 */
final class ServiceTester
{
    // PHPUnit's assertions take no named arguments: their messages are constants
    private const DISCONNECTION_RESPONDED = 'A disconnection got a response';
    private const NO_ERROR = 'The service did not fail, though an error was expected (expectError())';
    private const OTHER_ERROR = 'The service failed with another error than expected (expectError())';

    // Videotex the session received, since the connection: the screen is all of it, played
    private Vdt $vdt;

    private ?GatewayResponse $response = null;

    // Context sent with the last request: the one the gateway keeps when the response has none
    private string $sentContext = '';

    /** @var list<string> text typed for the next key, one string per line */
    private array $typed = [];

    /** @var ?class-string<\Throwable> error the next action is expected to fail with */
    private ?string $expectedError = null;

    /**
     * @param ContextSerializer $serializer the service's, to read the context of its
     *                                      responses back (context())
     * @param ErrorRecorder $errors the service's logger, recording its errors
     *
     * @throws \LogicException without PHPUnit, whose assertions it uses: the framework only
     *                         suggests it
     */
    private function __construct(
        private Service $service,
        private ContextSerializer $serializer,
        private ErrorRecorder $errors,
        private Terminal $terminal,
    ) {
        if (!class_exists(Assert::class)) {
            throw new \LogicException(
                'ServiceTester needs PHPUnit, for its assertions: composer require --dev phpunit/phpunit',
            );
        }
        $this->vdt = new Vdt();
    }

    /**
     * Tester of the service this builder's Kernel runs (KernelBuilder::buildService()): with
     * its context key (or withUnsignedContext()), maximum of page changes, messages and
     * loggers, the tester recording its errors besides them (ErrorRecorder, given to
     * KernelBuilder::withLogger())
     *
     * @param Terminal $terminal the user's, sent with each request
     *
     * @throws \LogicException without PHPUnit, whose assertions it uses: the framework only
     *                         suggests it; or without a key signing the context, nor
     *                         withUnsignedContext(), as for build()
     * @throws MessagesException if the messages miss some of the framework's
     * @throws InvalidValueException if the max page changes are negative (Sessions), or the
     *                               context's lifetime under a second or over a year with a key
     */
    public static function for(KernelBuilder $builder, Terminal $terminal = new Terminal()): self
    {
        $errors = new ErrorRecorder();
        $wired = $builder->withLogger($errors)->buildService();

        return new self($wired->service, $wired->serializer, $errors, $terminal);
    }

    /**
     * Expects the next action (connect(), press(), disconnect()) to fail with an exception of
     * this class, which the service responds to with its error message: the action then
     * doesn't rethrow it, and fails if the service doesn't fail, or fails with another. Only
     * the next action: the one after it fails on an error again. The expectation is checked by
     * that action only: without one, the test isn't failed for it
     *
     * @param class-string<\Throwable> $class
     */
    public function expectError(string $class = \Throwable::class): self
    {
        $this->expectedError = $class;

        return $this;
    }

    /**
     * Connects to the service, as a new session: an empty screen, no context, nothing typed
     *
     * @throws \Throwable the exception the service failed with, unless expected (expectError())
     */
    public function connect(): self
    {
        $this->vdt = new Vdt();
        $this->response = null;
        $this->typed = [];

        return $this->send(new GatewayRequest(ConnectionCode::Connect, terminal: $this->terminal));
    }

    /**
     * Types text in the input field, for the next key: one string per line of the field
     */
    public function type(string ...$lines): self
    {
        $this->typed = array_values($lines);

        return $this;
    }

    /**
     * Presses a function key, with what was typed (type())
     *
     * @throws \Throwable the exception the service failed with, unless expected (expectError())
     */
    public function press(FunctionKey $key): self
    {
        $request = new GatewayRequest($key, $this->typed, $this->keptContext(), $this->terminal);
        $this->typed = [];

        return $this->send($request);
    }

    /**
     * Disconnects: the service gives no response (Service::handle() gives null)
     *
     * @throws \Throwable the exception the service failed with, unless expected (expectError())
     */
    public function disconnect(): self
    {
        $response = $this->service->handle(
            new GatewayRequest(
                ConnectionCode::Disconnect,
                [],
                $this->response?->contextKept($this->sentContext) ?? '',
                $this->terminal,
            ),
        );
        // A failed disconnection gets the error response
        if (!$this->reportErrors()) {
            Assert::assertNull($response, self::DISCONNECTION_RESPONDED);
        }

        return $this;
    }

    /**
     * Asserts the screen (screen()) shows text, within a row: Screen::text() has a line per row
     */
    public function assertScreenContains(string $text): self
    {
        Assert::assertStringContainsString(
            $text,
            $this->screen()->text(),
            $this->failure("The screen doesn't show \"{$text}\""),
        );

        return $this;
    }

    /**
     * Asserts the screen (screen()) doesn't show text, within a row
     */
    public function assertScreenNotContains(string $text): self
    {
        Assert::assertStringNotContainsString(
            $text,
            $this->screen()->text(),
            $this->failure("The screen shows \"{$text}\""),
        );

        return $this;
    }

    /**
     * Asserts the text of a row (Screen::line()) contains text
     */
    public function assertLineContains(int $row, string $text): self
    {
        Assert::assertStringContainsString(
            $text,
            $this->screen()->line($row),
            $this->failure("Row {$row} doesn't show \"{$text}\""),
        );

        return $this;
    }

    /**
     * Asserts the status line (row 0) contains text, e.g. a message of Vdt::line0()
     */
    public function assertLine0(string $text): self
    {
        return $this->assertLineContains(0, $text);
    }

    /**
     * Asserts the route the user is at, after the last response (the one their next key goes
     * to)
     */
    public function assertRoute(string $route): self
    {
        Assert::assertSame($route, $this->context()->route(), $this->failure('Not at the expected route'));

        return $this;
    }

    /**
     * Asserts the user is sent to another service, at url (RunCommand::connectTo())
     */
    public function assertConnectsTo(string $url): self
    {
        Assert::assertEquals(
            new ServiceCallCommand($url, CallMode::Connect),
            $this->response()->command,
            $this->failure('Not connected at once to the expected service'),
        );

        return $this;
    }

    /**
     * Screen the user sees: every response since the connection, played
     */
    public function screen(): Screen
    {
        return Screen::of($this->vdt);
    }

    /**
     * Last response of the service
     */
    public function response(): GatewayResponse
    {
        return $this->response ?? throw new \LogicException('No response yet: connect() first');
    }

    /**
     * Context the next key is sent with, as the service will restore it
     * (ContextSerializer::unserialize()): the last response's, or the one kept before it when it
     * has none
     */
    public function context(): Context
    {
        return $this->serializer->unserialize($this->keptContext());
    }

    /**
     * @throws \Throwable the exception the service failed with, unless expected (expectError())
     */
    private function send(GatewayRequest $request): self
    {
        $response = $this->service->handle($request);
        $this->reportErrors();
        $this->response = $response ?? throw new \LogicException('No response to ' . $request->fctn());
        $this->sentContext = $request->context;
        $this->vdt = $this->vdt->append($this->response->vdt);

        return $this;
    }

    /**
     * Checks how the service handled the last request against what was expected
     * (expectError()), then expects no error of the next: the first error it logged, the
     * request's own (the one responding to it may follow), is rethrown when no error was
     * expected
     *
     * @return bool whether the service failed, as expected
     *
     * @throws \Throwable the exception the service failed with, unless expected
     */
    private function reportErrors(): bool
    {
        $errors = $this->errors->takeErrors();
        $expected = $this->expectedError;
        $this->expectedError = null;
        if ($expected === null) {
            if ($errors !== []) {
                throw $errors[0];
            }

            return false;
        }
        Assert::assertNotSame([], $errors, self::NO_ERROR);
        Assert::assertInstanceOf($expected, $errors[0], self::OTHER_ERROR . ': ' . $errors[0]->getMessage());

        return true;
    }

    /**
     * Context the gateway sends with the next key: the last response's, or, when it has none,
     * the one it kept before (GatewayResponse::contextKept())
     */
    private function keptContext(): string
    {
        return $this->response()->contextKept($this->sentContext);
    }

    /**
     * Message of a failed assertion, with the screen
     */
    private function failure(string $message): string
    {
        return "{$message}. Screen:\n" . rtrim($this->screen()->preview(), characters: "\n");
    }
}
