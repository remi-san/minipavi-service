<?php

declare(strict_types=1);

namespace MiniPaviService\Http;

use Nyholm\Psr7Server\ServerRequestCreatorInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * What public/index.php runs (run()): creates the PSR-7 request from the globals, has the
 * handler (PSR-15) handle it, and sends the response it returns. The only other place reading
 * them is MiniPaviCliGateway: MiniPaviCli reads the gateway's request (body and User-Agent)
 * itself. A PSR-15 handler itself (handle()), e.g. for a runtime giving it each request.
 */
final readonly class Kernel implements RequestHandlerInterface
{
    /**
     * @param ServerRequestCreatorInterface $requestCreator creates the request from the
     *                                                      globals, e.g. nyholm/psr7-server's
     *                                                      ServerRequestCreator
     */
    public function __construct(
        private RequestHandlerInterface $handler,
        private ServerRequestCreatorInterface $requestCreator,
        private ResponseEmitter $emitter,
    ) {}

    /**
     * Handles the request of the globals and sends the response
     */
    public function run(): void
    {
        $this->emitter->emit($this->handle($this->requestCreator->fromGlobals()));
    }

    /**
     * The response of the handler to request, not sent
     */
    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        return $this->handler->handle($request);
    }
}
