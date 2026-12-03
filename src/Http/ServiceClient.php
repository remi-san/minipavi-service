<?php

declare(strict_types=1);

namespace MiniPaviService\Http;

use MiniPaviService\Client\Client;
use MiniPaviService\Client\Html\HtmlClient;
use MiniPaviService\Client\Html\HtmlForm;
use MiniPaviService\Client\Html\HtmlRenderer;
use MiniPaviService\Client\MiniPavi\MiniPaviClient;
use MiniPaviService\Client\MiniPavi\MiniPaviCliGateway;
use MiniPaviService\Core\Service;
use MiniPaviService\Http\Dispatch\ConditionalRequestHandler;
use MiniPaviService\Http\Dispatch\FromMiniPaviGateway;
use MiniPaviService\Http\Dispatch\QueryParameterEquals;
use MiniPaviService\Http\Dispatch\RequestMatcher;
use MiniPaviService\Message\Messages;
use Psr\Log\LoggerInterface;

/**
 * A client the service is run through (ServiceRunner), for the requests its matcher matches:
 * what KernelBuilder builds the Dispatcher's cases of the service from, once the service is
 * built. The framework's are gateway() and web(); a service may give others
 * (KernelBuilder::withClient()).
 */
final readonly class ServiceClient
{
    /**
     * @param string $name of the client, in the Dispatcher's log (e.g. gateway, web); a client
     *                     given to KernelBuilder replaces the one of the same name
     */
    public function __construct(
        private string $name,
        private RequestMatcher $matcher,
        private Client $client,
    ) {}

    /**
     * The gateway's requests (FromMiniPaviGateway), through MiniPaviClient
     */
    public static function gateway(): self
    {
        return new self('gateway', new FromMiniPaviGateway(), new MiniPaviClient(new MiniPaviCliGateway()));
    }

    /**
     * Browsers asking ?web=true, through HtmlClient
     *
     * @param Messages $messages the service's, for the HTML client's texts
     * @param string $fontFile TrueType font of the HTML client's screen (HtmlRenderer)
     */
    public static function web(Messages $messages, string $fontFile): self
    {
        return new self(
            'web',
            new QueryParameterEquals('web', 'true'),
            new HtmlClient(new HtmlForm(new HtmlRenderer($fontFile), $messages), $messages),
        );
    }

    /**
     * Name of the client, in the Dispatcher's log
     */
    public function name(): string
    {
        return $this->name;
    }

    /**
     * The Dispatcher's case running this service through the client, for the requests the
     * matcher matches
     *
     * @param LoggerInterface $logger where responses that can't be given are logged
     */
    public function handlerFor(Service $service, LoggerInterface $logger): ConditionalRequestHandler
    {
        return new ConditionalRequestHandler(
            $this->name,
            $this->matcher,
            new ServiceRunner($service, $this->client, $logger),
        );
    }
}
