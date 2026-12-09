<?php

declare(strict_types=1);

namespace MiniPaviService\Http;

use MiniPaviService\Client\Html\HtmlFont;
use MiniPaviService\Core\Context\ContextSerializer;
use MiniPaviService\Core\Context\Signing\ContextSigner;
use MiniPaviService\Core\Context\Signing\HmacContextSigner;
use MiniPaviService\Core\Routing\Router;
use MiniPaviService\Core\Service;
use MiniPaviService\Core\Sessions;
use MiniPaviService\InvalidValueException;
use MiniPaviService\Message\Messages;
use MiniPaviService\Message\MessagesException;
use Psr\Log\LoggerInterface;

/**
 * What KernelBuilder wires the Service from: the service's router and messages, how its
 * context is signed and its lifetime, and the page changes allowed in a request. It also gives the clients
 * that need the service's messages (webClient()). Immutable: each with...() gives a copy
 * changing one thing.
 *
 * @internal
 */
final readonly class ServiceWiring
{
    /**
     * @param Messages $messages the service's
     * @param ?ContextSigning $signing how the context is signed; null: not chosen yet
     * @param int $maxPageChanges page changes allowed in one request (Sessions)
     * @param int $contextLifetime seconds a signed context is valid for (HmacContextSigner)
     */
    public function __construct(
        private Router $router,
        private Messages $messages,
        private ?ContextSigning $signing = null,
        private int $maxPageChanges = Sessions::MAX_PAGE_CHANGES,
        private int $contextLifetime = HmacContextSigner::LIFETIME,
    ) {}

    /**
     * This wiring, signing the context as chosen; null: not chosen
     */
    public function withSigning(?ContextSigning $signing): self
    {
        return new self($this->router, $this->messages, $signing, $this->maxPageChanges, $this->contextLifetime);
    }

    /**
     * This wiring, allowing these page changes in one request
     */
    public function withMaxPageChanges(int $maxPageChanges): self
    {
        return new self($this->router, $this->messages, $this->signing, $maxPageChanges, $this->contextLifetime);
    }

    /**
     * This wiring, a signed context being valid for these seconds
     */
    public function withContextLifetime(int $contextLifetime): self
    {
        return new self($this->router, $this->messages, $this->signing, $this->maxPageChanges, $contextLifetime);
    }

    /**
     * The browsers' client of the service (ServiceClient::web()), with its messages, its
     * screen in this font
     */
    public function webClient(HtmlFont $font): ServiceClient
    {
        return ServiceClient::web($this->messages, $font);
    }

    /**
     * The signer the service chose (ContextSigning::signer(), with the context's lifetime,
     * logging to logger); null if it chose none
     *
     * @throws InvalidValueException if the context's lifetime is under a second or over a year,
     *                               with a key
     *                               (HmacContextSigner)
     */
    public function chosenSigner(LoggerInterface $logger): ?ContextSigner
    {
        return $this->signing?->signer($this->contextLifetime, $logger);
    }

    /**
     * The Service, with the serializer of its contexts signing them with this signer, logging
     * to logger
     *
     * @throws MessagesException if the messages miss some of the framework's
     * @throws InvalidValueException if the max page changes are negative (Sessions)
     */
    public function wired(ContextSigner $signer, LoggerInterface $logger): WiredService
    {
        $serializer = new ContextSerializer($this->router, $signer);

        return new WiredService(
            new Service(new Sessions($serializer, $this->router, $this->maxPageChanges), $this->messages, $logger),
            $serializer,
        );
    }
}
