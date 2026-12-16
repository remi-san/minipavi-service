<?php

declare(strict_types=1);

namespace MiniPaviService\Tests\Core\Service;

use MiniPaviService\Controller\ControllerState;
use MiniPaviService\Controller\Parameters\NoParameters;
use MiniPaviService\Controller\Response\ChangePage;
use MiniPaviService\Controller\Response\DisplayPage;
use MiniPaviService\Controller\Response\KeepingResponse;
use MiniPaviService\Core\Context\ContextSerializer;
use MiniPaviService\Core\Context\KeptRoute;
use MiniPaviService\Core\RequestFlow;
use MiniPaviService\Core\RequestServer;
use MiniPaviService\Core\Service;
use MiniPaviService\Core\Sessions;
use MiniPaviService\Gateway\Command\WaitForKeyCommand;
use MiniPaviService\Gateway\GatewayRequest;
use MiniPaviService\Gateway\GatewayResponse;
use MiniPaviService\Gateway\RefusedRequestException;
use MiniPaviService\Message\Messages;
use MiniPaviService\Message\MessagesException;
use MiniPaviService\Message\MessagesXmlParser;
use MiniPaviService\Minitel\ConnectionCode;
use MiniPaviService\Minitel\FunctionKey;
use MiniPaviService\Tests\Support\Service\FailingSigner;
use MiniPaviService\Tests\Support\Service\RecordingService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LogLevel;

/**
 * The service's errors, as the gateway sees them (Service::handle()): logged, responded to on
 * line 0, and the session starting again after them
 */
#[CoversClass(NoParameters::class)]
#[CoversClass(ChangePage::class)]
#[CoversClass(DisplayPage::class)]
#[CoversClass(KeepingResponse::class)]
#[CoversClass(KeptRoute::class)]
#[CoversClass(RequestFlow::class)]
#[CoversClass(RequestServer::class)]
#[CoversClass(Service::class)]
#[CoversClass(Sessions::class)]
#[CoversClass(GatewayResponse::class)]
final class ServiceErrorsTest extends TestCase
{
    private RecordingService $service;

    protected function setUp(): void
    {
        $this->service = new RecordingService();
    }

    public function testErrorIsLoggedAndRespondedToOnLine0(): void
    {
        $response = $this->service->goTo('broken');

        self::assertStringContainsString(RecordingService::errorMessage(), RecordingService::line0($response));
        self::assertEquals(new WaitForKeyCommand(), $response->command);
        $error = $this->service->error();
        self::assertStringContainsString('Template data missing', $error->getMessage());
        self::assertInstanceOf(\RuntimeException::class, $error);
    }

    public function testARequestThatCouldntBeReadIsRespondedToAsAnError(): void
    {
        // As ServiceRunner calls it, when its client can't read the request
        $failure = new \RuntimeException('Not a request of the gateway');

        $response = $this->service->service()->unreadable($failure);

        self::assertStringContainsString(RecordingService::errorMessage(), RecordingService::line0($response));
        self::assertSame($failure, $this->service->error());
        self::assertSame([], $this->service->requests());
    }

    public function testARequestRefusedIsRespondedToAsAnErrorLoggedAsAWarning(): void
    {
        // As ServiceRunner calls it, when its client refuses the request (e.g. a page posted
        // back by hand)
        $refusal = new class('Forged page') extends \RuntimeException implements RefusedRequestException {};

        $response = $this->service->service()->refused($refusal);

        self::assertStringContainsString(RecordingService::errorMessage(), RecordingService::line0($response));
        self::assertSame(
            [[LogLevel::WARNING, 'Request refused', ['exception' => $refusal]]],
            $this->service->logger->records,
        );
        self::assertSame([], $this->service->requests());
    }

    public function testAnErrorThatCantBeRespondedToIsCritical(): void
    {
        // No context can be signed: not even the error response's
        $router = $this->service->router();
        $service = new Service(
            new Sessions(new ContextSerializer($router, new FailingSigner()), $router),
            (new MessagesXmlParser())->defaults(),
            logger: $this->service->logger,
        );

        self::assertNull($service->handle(new GatewayRequest(ConnectionCode::Connect)));
        self::assertSame([LogLevel::INFO, LogLevel::ERROR, LogLevel::CRITICAL], $this->service->levels());
        [, $message, $context] = $this->service->logger->records[2];
        self::assertSame('Cannot respond to the error', $message);
        $exception = $context['exception'] ?? null;
        self::assertInstanceOf(\RuntimeException::class, $exception);
        self::assertSame('Cannot sign', $exception->getMessage());
    }

    public function testNextKeyAfterAnErrorStartsAgainAtTheDefaultRoute(): void
    {
        // The menu kept its state before the error
        $error = $this->service->goTo('broken');

        self::assertSame('menu', RecordingService::contentOf($this->service->press($error, key: FunctionKey::Summary)));
        self::assertSame(ControllerState::Init, $this->service->lastRequest('menu')->state);
        self::assertSame(FunctionKey::Summary, $this->service->lastRequest('menu')->key);
    }

    public function testErrorOfTheDefaultRouteIsRespondedToOnce(): void
    {
        // On a connection, the default controller fails: no loop, an error response
        $this->service->startAt('broken');

        self::assertStringContainsString(
            RecordingService::errorMessage(),
            RecordingService::line0($this->service->connect()),
        );
        self::assertCount(1, $this->service->requests()['broken'] ?? []);
    }

    public function testErrorMessageCanBeChanged(): void
    {
        $router = $this->service->router();
        $service = new Service(
            new Sessions(new ContextSerializer($router), $router),
            (new MessagesXmlParser())
                ->defaults()
                ->with(['error' => 'Oops']),
            logger: $this->service->logger,
        );

        self::assertStringContainsString(
            'Oops',
            RecordingService::line0($service->handle(new GatewayRequest(FunctionKey::Send, [], 'not a context'))),
        );
    }

    public function testMessagesMustHaveTheFrameworks(): void
    {
        $this->expectException(MessagesException::class);
        $this->expectExceptionMessage('No text for the messages: error, page.first, page.last, endkey, endkey.shift');

        $router = $this->service->router();
        new Service(new Sessions(new ContextSerializer($router), $router), new Messages(['other' => 'x']));
    }

    public function testKeepingMoreThanTheGatewayGivesBackIsAnError(): void
    {
        // Rather than a context the gateway would cut, and the next request couldn't read
        $response = $this->service->goTo('hoarding');

        self::assertStringContainsString(RecordingService::errorMessage(), RecordingService::line0($response));
        self::assertStringContainsString(
            'more than the 64000 the gateway gives back',
            $this->service->error()->getMessage(),
        );
        self::assertSame(
            'menu',
            RecordingService::contentOf($this->service->press($response, key: FunctionKey::Summary)),
        );
    }

    public function testKeepingParametersOfAnotherClassIsAnError(): void
    {
        $response = $this->service->goTo('mistyped');

        self::assertStringContainsString(RecordingService::errorMessage(), RecordingService::line0($response));
        self::assertStringContainsString(
            'keeps parameters of MiniPaviService\\Controller\\Parameters\\NoParameters, not MiniPaviService\\Controller\\Pagination\\PageParameters',
            $this->service->error()->getMessage(),
        );
    }
}
