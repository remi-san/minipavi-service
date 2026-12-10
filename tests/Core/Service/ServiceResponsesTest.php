<?php

declare(strict_types=1);

namespace MiniPaviService\Tests\Core\Service;

use MiniPaviService\Controller\ControllerState;
use MiniPaviService\Controller\Pagination\PageParameters;
use MiniPaviService\Controller\Response;
use MiniPaviService\Controller\Response\DisplayPage;
use MiniPaviService\Controller\Response\KeepingResponse;
use MiniPaviService\Controller\Response\RunCommand;
use MiniPaviService\Core\Context\KeptRoute;
use MiniPaviService\Core\Context\SerializedContexts;
use MiniPaviService\Core\RequestFlow;
use MiniPaviService\Core\RequestServer;
use MiniPaviService\Core\Service;
use MiniPaviService\Core\Sessions;
use MiniPaviService\Gateway\Command\CallMode;
use MiniPaviService\Gateway\Command\InputCommand;
use MiniPaviService\Gateway\Command\PrefilledCommand;
use MiniPaviService\Gateway\Command\ServiceCallCommand;
use MiniPaviService\Gateway\Command\WaitForKeyCommand;
use MiniPaviService\Gateway\GatewayRequest;
use MiniPaviService\Gateway\GatewayResponse;
use MiniPaviService\Minitel\ConnectionCode;
use MiniPaviService\Minitel\FunctionKey;
use MiniPaviService\Minitel\InputField;
use MiniPaviService\Minitel\Position;
use MiniPaviService\Minitel\Span;
use MiniPaviService\Tests\Support\Service\ClearAndShow;
use MiniPaviService\Tests\Support\Service\RecordingService;
use MiniPaviService\Tests\Support\Service\ShowOnly;
use MiniPaviService\Vdt\Screen\Screen;
use MiniPaviService\Vdt\Vdt;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * What the service sends for each response of a controller, as the gateway sees it
 * (Service::handle()): the content and the command, the context sent with them, and the state
 * and parameters the controller runs on with the next key
 */
#[CoversClass(DisplayPage::class)]
#[CoversClass(KeepingResponse::class)]
#[CoversClass(RunCommand::class)]
#[CoversClass(KeptRoute::class)]
#[CoversClass(RequestFlow::class)]
#[CoversClass(SerializedContexts::class)]
#[CoversClass(RequestServer::class)]
#[CoversClass(Service::class)]
#[CoversClass(Sessions::class)]
#[CoversClass(GatewayResponse::class)]
#[CoversClass(CallMode::class)]
#[CoversClass(PrefilledCommand::class)]
#[CoversClass(ServiceCallCommand::class)]
#[CoversClass(WaitForKeyCommand::class)]
final class ServiceResponsesTest extends TestCase
{
    // The context of a new session of the test service (RecordingService::responseTo()): at
    // its default route, keeping nothing
    private const NEW_SESSION = '{"route":"respond","states":{},"parameters":{}}';

    private RecordingService $service;

    protected function setUp(): void
    {
        $this->service = new RecordingService();
    }

    public function testDisplayRespondsWithTheContentAndKeepsItsStateAndParameters(): void
    {
        $response = $this->service->responseTo(
            new DisplayPage(new Vdt('Hello'), ControllerState::Display, new PageParameters(2)),
        );

        self::assertSame('Hello', $response->vdt->toString());
        // To this service, waiting for the user
        self::assertEquals(new WaitForKeyCommand(), $response->command);
        $next = $this->service->nextRequest($response);
        self::assertSame(ControllerState::Display, $next->state);
        self::assertEquals(new PageParameters(2), $next->parameters);
    }

    public function testDisplayReadsTheNextKeyWithTheDefaultParameters(): void
    {
        $next = $this->service->nextRequest($this->service->responseTo(new DisplayPage(new Vdt('Hello'))));

        self::assertSame(ControllerState::ReadInput, $next->state);
        self::assertEquals(new PageParameters(), $next->parameters);
    }

    public function testDisplayCanKeepTheInitialState(): void
    {
        $next = $this->service->nextRequest($this->service->responseTo(new DisplayPage(new Vdt('Hello'), state: null)));

        self::assertSame(ControllerState::Init, $next->state);
    }

    public function testReadInputRespondsWithTheCommand(): void
    {
        $command = new InputCommand(new InputField(new Span(new Position(2, 1), 4), validWith: [FunctionKey::Send]));

        $response = $this->service->responseTo(RunCommand::readInput(new Vdt('Code ?'), $command));

        self::assertSame('Code ?', $response->vdt->toString());
        self::assertSame($command, $response->command);
        // What is typed comes back to the controller, reading it
        $next = $this->service->nextRequest($response);
        self::assertSame(ControllerState::ReadInput, $next->state);
        self::assertEquals(new PageParameters(), $next->parameters);
    }

    public function testReadInputKeepsItsParameters(): void
    {
        $next = $this->service->nextRequest($this->service->responseTo(RunCommand::readInput(
            new Vdt('Code ?'),
            command: null,
            parameters: new PageParameters(2),
        )));

        self::assertSame(ControllerState::ReadInput, $next->state);
        self::assertEquals(new PageParameters(2), $next->parameters);
    }

    /**
     * @return iterable<string, array{Response<ControllerState>}>
     */
    public static function inputsRead(): iterable
    {
        $command = new InputCommand(new InputField(new Span(new Position(2, 1), 4), validWith: [FunctionKey::Send]));

        yield 'readInput()' => [RunCommand::readInput(new Vdt('Code ?'), $command)];
        // Given its state, as it is built directly
        yield 'a command built directly' => [new RunCommand(new Vdt('Code ?'), $command, ControllerState::ReadInput)];
    }

    /**
     * @param Response<ControllerState> $response
     */
    #[DataProvider('inputsRead')]
    public function testWhatIsTypedReachesTheControllerReadingIt(Response $response): void
    {
        $this->service->press($this->service->responseTo($response), key: FunctionKey::Send, content: ['3615']);

        // Not dropped: the controller reads it, rather than starting again (onInit())
        $next = $this->service->lastRequest('respond');
        self::assertSame(ControllerState::ReadInput, $next->state);
        self::assertSame([FunctionKey::Send, ['3615']], [$next->key, $next->content]);
    }

    public function testReadInputWithoutCommandOnlySendsTheContent(): void
    {
        // Page::inputCommand() gives null for a page without <input>
        $response = $this->service->responseTo(RunCommand::readInput(new Vdt('Hello'), command: null));

        self::assertSame('Hello', $response->vdt->toString());
        self::assertEquals(new WaitForKeyCommand(), $response->command);
    }

    public function testConnectToSendsTheUserToTheOtherServiceWithANewSessionsContext(): void
    {
        $response = $this->service->responseTo(RunCommand::connectTo(
            'https://example.org/service',
            new Vdt('Cnx en cours'),
        ));

        self::assertSame('Cnx en cours', $response->vdt->toString());
        self::assertEquals(
            new ServiceCallCommand('https://example.org/service', CallMode::Connect),
            $response->command,
        );
        // Nothing of this session goes to the other service: the context of a new one, at the
        // default route, keeping nothing. Not empty, as the gateway would keep the one it had
        self::assertSame(self::NEW_SESSION, $response->context);
    }

    public function testACallToAnotherServiceSendsANewSessionsContextWhateverTheResponseKeeps(): void
    {
        $response = $this->service->responseTo(
            new RunCommand(
                new Vdt(),
                new ServiceCallCommand('https://example.org/service', CallMode::Connect),
                ControllerState::Display,
                new PageParameters(4),
            ),
        );

        self::assertSame(self::NEW_SESSION, $response->context);
    }

    public function testAUserComingBackFromAnotherServiceStartsANewSession(): void
    {
        $this->service->responseTo(RunCommand::connectTo('https://example.org/service'));
        $this->service->forgetRequests();

        // Called back by the other service, as a new connection
        $this->service->handle(new GatewayRequest(ConnectionCode::DirectConnect, terminal: $this->service->terminal));

        // At the default route, from its initial state
        $back = $this->service->lastRequest('respond');
        self::assertSame(ControllerState::Init, $back->state);
        self::assertEquals(new PageParameters(), $back->parameters);
    }

    public function testRunCommandSendsAnyCommand(): void
    {
        // A direct call, as the continuation of the session: neither readInput() nor connectTo()
        // gives one
        $command = new ServiceCallCommand('https://example.org/', CallMode::Direct);

        $response = $this->service->responseTo(new RunCommand(new Vdt(), $command, null));

        // Without content: none sent
        self::assertSame('', $response->vdt->toString());
        self::assertSame($command, $response->command);
        self::assertSame(ControllerState::Init, $this->service->nextRequest($response)->state);
    }

    public function testADirectCallSendsTheContextReadBackWithTheNextRequest(): void
    {
        $response = $this->service->responseTo(
            new RunCommand(
                new Vdt(),
                new ServiceCallCommand('https://example.org/', CallMode::Direct),
                ControllerState::Display,
                new PageParameters(4),
            ),
        );

        // The continuation of the session: its controller runs on what it kept
        $next = $this->service->nextRequest($response);
        self::assertSame(ControllerState::Display, $next->state);
        self::assertEquals(new PageParameters(4), $next->parameters);
    }

    public function testAResponseOfItsOwnNeedsNoChangeToTheService(): void
    {
        $response = $this->service->responseTo(new ClearAndShow('Hello'));

        self::assertStringStartsWith('Hello', Screen::of($response->vdt)->line(1));
        // Its state and parameters are kept, as for any response
        $next = $this->service->nextRequest($response);
        self::assertSame(ControllerState::Display, $next->state);
        self::assertEquals(new PageParameters(1), $next->parameters);
    }

    public function testAResponseOfItsOwnCanImplementResponse(): void
    {
        $response = $this->service->responseTo(new ShowOnly('Hello'));

        self::assertStringStartsWith('Hello', Screen::of($response->vdt)->line(1));
        // Keeping nothing, the controller keeps what it had: its initial state and parameters
        $next = $this->service->nextRequest($response);
        self::assertSame(ControllerState::Init, $next->state);
        self::assertEquals(new PageParameters(), $next->parameters);
    }
}
