<?php

declare(strict_types=1);

namespace MiniPaviService\Http;

use MiniPaviService\Core\Context\Signing\ContextSigner;
use MiniPaviService\Core\Service;
use MiniPaviService\Http\Dispatch\ConditionalRequestHandler;
use MiniPaviService\Http\Dispatch\Dispatcher;
use MiniPaviService\Http\Emulator\EmulatorConfig;
use MiniPaviService\Http\Emulator\EmulatorRedirect;
use MiniPaviService\Http\Url\Origin;
use MiniPaviService\Http\Url\RequestUrl;
use MiniPaviService\Http\Url\WithUrls;
use MiniPaviService\InvalidValueException;
use Psr\Http\Server\RequestHandlerInterface;
use Psr\Log\LoggerInterface;

/**
 * What KernelBuilder wires the handler of the requests from, around the Service: where the
 * scheme and host of the service's URLs come from, the service's handlers, its clients, and
 * the emulator the other requests are sent to. Immutable: each with...() gives a copy
 * changing one thing.
 *
 * @internal
 */
final readonly class HandlerWiring
{
    /**
     * @param ?ServiceUrlSource $urlSource where the scheme and host of the service's URLs come
     *                                     from; null: not chosen yet
     * @param EmulatorConfig $emulator where the requests no handler nor client takes are sent
     * @param list<ConditionalRequestHandler> $handlers the service's, tried first
     * @param array<string, ServiceClient> $clients tried next, in this order, by name
     */
    public function __construct(
        private ?ServiceUrlSource $urlSource = null,
        private EmulatorConfig $emulator = new EmulatorConfig(),
        private array $handlers = [],
        private array $clients = [],
    ) {}

    /**
     * This wiring, the scheme and host of the service's URLs from urlSource; null: not chosen
     */
    public function withUrlSource(?ServiceUrlSource $urlSource): self
    {
        return new self($urlSource, $this->emulator, $this->handlers, $this->clients);
    }

    /**
     * Where the service chose its URLs' scheme and host to come from (ServiceUrlSource::origin(),
     * logging to logger); null if it chose nowhere
     */
    public function chosenOrigin(LoggerInterface $logger): ?Origin
    {
        return $this->urlSource?->origin($logger);
    }

    /**
     * This wiring, sending browsers to this emulator
     */
    public function withEmulator(EmulatorConfig $emulator): self
    {
        return new self($this->urlSource, $emulator, $this->handlers, $this->clients);
    }

    /**
     * This wiring, trying this handler of the service after those already given
     */
    public function withHandler(ConditionalRequestHandler $handler): self
    {
        return new self($this->urlSource, $this->emulator, [...$this->handlers, $handler], $this->clients);
    }

    /**
     * This wiring, running the service through this client after those already given, or in
     * the place of the one of the same name
     */
    public function withClient(ServiceClient $client): self
    {
        // Assigned, not spread: a spread renumbers the names PHP takes as integers ('1')
        $clients = $this->clients;
        $clients[$client->name()] = $client;

        return new self($this->urlSource, $this->emulator, $this->handlers, $clients);
    }

    /**
     * This wiring, without the client of this name, nor its resources
     *
     * @throws InvalidValueException if no client has this name
     */
    public function withoutClient(string $name): self
    {
        if (!array_key_exists($name, $this->clients)) {
            $clients = $this->clients === []
                ? 'there are no clients'
                : 'the clients are ' . implode(', ', array_keys($this->clients));

            throw new InvalidValueException("No client named {$name} to take out; {$clients}");
        }

        $clients = $this->clients;
        unset($clients[$name]);

        return new self($this->urlSource, $this->emulator, $this->handlers, $clients);
    }

    /**
     * What the Kernel has handle the request: WithUrls, computing the service's URLs with the
     * scheme and host from origin, then the Dispatcher, trying the service's handlers, then
     * its clients (each with its resources), each running this service, and sending the other
     * requests to the emulator; each logging to logger. The clients are given signer, the
     * service's, which signs its context (ServiceClient::handlersFor())
     */
    public function handler(
        Service $service,
        ContextSigner $signer,
        Origin $origin,
        LoggerInterface $logger,
    ): RequestHandlerInterface {
        $handlers = $this->handlers;
        foreach ($this->clients as $client) {
            $handlers = [...$handlers, ...$client->handlersFor($service, $signer, $logger)];
        }

        return new WithUrls(
            new Dispatcher($handlers, new EmulatorRedirect($this->emulator, $logger), $logger),
            new RequestUrl($origin),
        );
    }
}
