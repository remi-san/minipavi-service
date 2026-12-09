<?php

declare(strict_types=1);

namespace MiniPaviService\Tests\Core\Service;

use MiniPaviService\Controller\ControllerState;
use MiniPaviService\Controller\Pagination\PageParameters;
use MiniPaviService\Controller\Parameters\NoParameters;
use MiniPaviService\Controller\Response\ChangePage;
use MiniPaviService\Controller\Response\DisplayPage;
use MiniPaviService\Controller\Response\KeepingResponse;
use MiniPaviService\Core\Context\KeptRoute;
use MiniPaviService\Core\RequestFlow;
use MiniPaviService\Core\RequestServer;
use MiniPaviService\Core\Service;
use MiniPaviService\Core\Sessions;
use MiniPaviService\Gateway\GatewayResponse;
use MiniPaviService\Minitel\FunctionKey;
use MiniPaviService\Tests\Support\Service\RecordingService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The service's page changes, as the gateway sees them (Service::handle()): the controller they
 * start and the one they leave, and how many one request allows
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
final class ServicePageChangesTest extends TestCase
{
    private RecordingService $service;

    protected function setUp(): void
    {
        $this->service = new RecordingService();
    }

    public function testChangePageStartsTheTargetAtInitWithItsParametersWithoutTheInput(): void
    {
        $this->service->press($this->service->connect(), key: FunctionKey::Send, content: ['1']);

        // The directory must not read the menu's "1" as a code
        $directory = $this->service->lastRequest('directory');
        self::assertSame(ControllerState::Init, $directory->state);
        self::assertEquals(new PageParameters(1), $directory->parameters);
        self::assertNull($directory->key);
        self::assertSame([], $directory->content);
        self::assertSame(RecordingService::TERMINAL_ADDRESS, $directory->terminal->remoteAddr);
    }

    public function testChangePageResetsTheControllerLeft(): void
    {
        // The menu reads the next key, then is left for the directory, which goes back to it
        $directory = $this->service->press($this->service->connect(), key: FunctionKey::Send);
        $this->service->press($directory, key: FunctionKey::Summary);

        self::assertSame(ControllerState::Init, $this->service->lastRequest('menu')->state);
    }

    public function testEndlessPageChangesAreStoppedAndRespondedToWithAnError(): void
    {
        $menu = $this->service->connect();
        $this->service->forgetRequests();

        $response = $this->service->press($menu, key: FunctionKey::Next, content: ['ping']);

        self::assertStringContainsString(RecordingService::errorMessage(), RecordingService::line0($response));
        // The menu, then the page changes allowed (10 by default), and no more
        self::assertCount(10 + 1, array_merge(...array_values($this->service->requests())));
        self::assertStringContainsString(
            'Too many page changes in one request (more than 10): menu → ping → pong → ping',
            $this->service->error()->getMessage(),
        );
    }

    public function testThePageChangesAllowedCanBeGiven(): void
    {
        $this->service->allowPageChanges(2);
        $menu = $this->service->connect();
        $this->service->forgetRequests();

        $response = $this->service->press($menu, key: FunctionKey::Next, content: ['ping']);

        self::assertStringContainsString(RecordingService::errorMessage(), RecordingService::line0($response));
        self::assertCount(2 + 1, array_merge(...array_values($this->service->requests())));
        self::assertStringContainsString(
            'Too many page changes in one request (more than 2): menu → ping → pong → ping',
            $this->service->error()->getMessage(),
        );
    }

    public function testNoPageChangeCanBeAllowed(): void
    {
        $this->service->allowPageChanges(0);
        $menu = $this->service->connect();
        $this->service->forgetRequests();

        $response = $this->service->press($menu, key: FunctionKey::Next, content: ['ping']);

        self::assertStringContainsString(RecordingService::errorMessage(), RecordingService::line0($response));
        self::assertCount(1, array_merge(...array_values($this->service->requests())));
        self::assertStringContainsString(
            'Too many page changes in one request (more than 0): menu → ping',
            $this->service->error()->getMessage(),
        );
    }
}
