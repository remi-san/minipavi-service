<?php

declare(strict_types=1);

namespace MiniPaviService\Http;

use MiniPaviService\Client\Html\HtmlFont;
use MiniPaviService\Client\Html\HtmlPath;
use MiniPaviService\Client\MiniPavi\MiniPaviClient;
use MiniPaviService\Client\MiniPavi\MiniPaviCliGateway;
use MiniPaviService\Core\Context\Signing\ContextSigner;
use MiniPaviService\Core\Service;
use MiniPaviService\Http\Dispatch\AtHtmlPath;
use MiniPaviService\Http\Dispatch\ConditionalRequestHandler;
use MiniPaviService\Http\Dispatch\FromMiniPaviGateway;
use MiniPaviService\Http\Dispatch\RequestMatcher;
use MiniPaviService\Message\Messages;
use Psr\Log\LoggerInterface;

/**
 * A client the service is run through (ServiceRunner), for the requests its matcher matches,
 * with what its pages load (e.g. the browsers' font): what KernelBuilder builds the
 * Dispatcher's cases of the service from, once the service is built. The framework's are
 * gateway() and web(); a service may give others (KernelBuilder::withClient()), or take one
 * out (KernelBuilder::withoutClient()).
 */
final readonly class ServiceClient
{
    /**
     * @param string $name of the client, in the Dispatcher's log (e.g. gateway, web); a client
     *                     given to KernelBuilder replaces the one of the same name, with its
     *                     resources
     * @param ClientWiring $client the client, once the service's context signer is chosen
     *                             (e.g. GivenClient, for a client given as it is)
     * @param list<ConditionalRequestHandler> $resources what the client's pages load, each at
     *                                                   its own URL, tried before the client
     *                                                   (e.g. web()'s font)
     */
    public function __construct(
        private string $name,
        private RequestMatcher $matcher,
        private ClientWiring $client,
        private array $resources = [],
    ) {}

    /**
     * The gateway's requests (FromMiniPaviGateway), through MiniPaviClient
     */
    public static function gateway(): self
    {
        return new self(
            'gateway',
            new FromMiniPaviGateway(),
            new GivenClient(new MiniPaviClient(new MiniPaviCliGateway())),
        );
    }

    /**
     * Browsers asking for the HTML view, web next to the service's script (HtmlPath::Page),
     * through HtmlClient, its pages signed with the service's context signer
     * (WebClientWiring), and the font of its pages at its own URL (HtmlFont), named web-font
     * in the Dispatcher's log
     *
     * @param Messages $messages the service's, for the HTML client's texts
     * @param HtmlFont $font the font of the HTML client's screen
     */
    public static function web(Messages $messages, HtmlFont $font): self
    {
        return new self('web', new AtHtmlPath(HtmlPath::Page), new WebClientWiring($messages), [
            new ConditionalRequestHandler('web-font', new AtHtmlPath(HtmlPath::Font), $font),
        ]);
    }

    /**
     * Name of the client, in the Dispatcher's log
     */
    public function name(): string
    {
        return $this->name;
    }

    /**
     * The Dispatcher's cases of the client: its resources, then the service run through the
     * client, for the requests the matcher matches
     *
     * @param ContextSigner $signer the service's, which signs its context (e.g. HtmlClient's
     *                              pages are signed with it too)
     * @param LoggerInterface $logger where responses that can't be given are logged
     *
     * @return list<ConditionalRequestHandler>
     */
    public function handlersFor(Service $service, ContextSigner $signer, LoggerInterface $logger): array
    {
        return [
            ...$this->resources,
            new ConditionalRequestHandler(
                $this->name,
                $this->matcher,
                new ServiceRunner($service, $this->client->client($signer), $logger),
            ),
        ];
    }
}
