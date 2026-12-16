<?php

declare(strict_types=1);

namespace MiniPaviService\Core;

use MiniPaviService\Gateway\GatewayRequest;
use MiniPaviService\Gateway\GatewayResponse;
use MiniPaviService\Gateway\RefusedRequestException;
use MiniPaviService\Gateway\Responder;
use MiniPaviService\Message\FrameworkMessage;
use MiniPaviService\Message\Messages;
use MiniPaviService\Message\MessagesException;
use MiniPaviService\Message\MessagesXmlParser;
use MiniPaviService\Minitel\Terminal;
use MiniPaviService\Vdt\Vdt;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;

/**
 * Responds to a request of the gateway: restores the context, and runs the controller of its
 * route until a response responds to the gateway (RequestFlow). It owns the context. Without
 * I/O: the gateway client (MiniPaviClient) reads the request and sends the response.
 */
final readonly class Service implements Responder
{
    private Messages $messages;

    /**
     * @param Sessions $sessions where the requests run: a new session, or the one of their
     *                           context
     * @param Messages $messages the service's, for the message of a failed request
     *                           (FrameworkMessage::Error), e.g. MessagesXmlParser::defaults()
     * @param LoggerInterface $logger where connections, disconnections, refused requests and
     *                                errors are logged; none by default
     *
     * @throws MessagesException if the messages miss some of the framework's
     */
    public function __construct(
        private Sessions $sessions,
        Messages $messages,
        private LoggerInterface $logger = new NullLogger(),
    ) {
        $this->messages = $messages->check(...FrameworkMessage::cases());
    }

    /**
     * Response to a request of the gateway, null for a disconnection or a background call
     * (nothing to respond to). An error (exception or PHP error) is logged and responded to:
     * see error(); so is a request refused, e.g. for its context (see refused())
     */
    public function handle(GatewayRequest $request): ?GatewayResponse
    {
        try {
            return $this->respond($request);
        } catch (RefusedRequestException $e) {
            return $this->refused($e);
        } catch (\Throwable $e) {
            return $this->error($e);
        }
    }

    /**
     * Response to a request that couldn't be read (by the client, ServiceRunner), as to one
     * that failed: see error()
     */
    public function unreadable(\Throwable $error): ?GatewayResponse
    {
        return $this->error($error);
    }

    /**
     * Response to a request refused: its context (forged, expired, unreadable), or what a
     * client refuses to read (e.g. a page the browser posted back, or a gateway's request that
     * isn't JSON, ServiceRunner), as to one that failed (error()), but logged as a warning:
     * anyone can send one, so it isn't an error of the service
     */
    public function refused(RefusedRequestException $refusal): ?GatewayResponse
    {
        $this->logger->warning('Request refused', ['exception' => $refusal]);

        return $this->errorResponse();
    }

    /**
     * Response to a request that failed: the error logged, and the error response
     * (errorResponse())
     */
    private function error(\Throwable $error): ?GatewayResponse
    {
        $this->logger->error('Error serving the request', ['exception' => $error]);

        return $this->errorResponse();
    }

    /**
     * The error shown on line 0, the next key running the default route (not now, in case it
     * is the one failing). Null if even that fails
     */
    private function errorResponse(): ?GatewayResponse
    {
        try {
            // The context keeps nothing: the default controller starts at its initial state
            return $this->sessions
                ->start(new Terminal())
                ->respond(Vdt::line0($this->messages->get(FrameworkMessage::Error)));
        } catch (\Throwable $e) {
            $this->logger->critical('Cannot respond to the error', ['exception' => $e]);

            return null;
        }
    }

    /**
     * Response the request's key says (RequestServer); a key the framework doesn't know
     * (null) continues the session, as a function key does
     */
    private function respond(GatewayRequest $request): ?GatewayResponse
    {
        $server = new RequestServer($this->sessions, $request, $this->logger);

        return $request->key === null ? $server->continueSession(null) : $request->key->handleWith($server);
    }
}
