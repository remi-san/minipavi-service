<?php

declare(strict_types=1);

namespace MiniPaviService\Http;

use MiniPaviService\Client\Html\HtmlFont;
use MiniPaviService\Core\Context\Signing\ContextSigner;
use MiniPaviService\Core\Routing\Router;
use MiniPaviService\Core\Sessions;
use MiniPaviService\Http\Dispatch\ConditionalRequestHandler;
use MiniPaviService\Http\Emulator\EmulatorConfig;
use MiniPaviService\Http\Url\RequestOrigin;
use MiniPaviService\Http\Url\ServiceUrl;
use MiniPaviService\InvalidValueException;
use MiniPaviService\Message\Messages;
use MiniPaviService\Message\MessagesException;
use MiniPaviService\Message\MessagesXmlParser;
use Nyholm\Psr7\Factory\Psr17Factory;
use Nyholm\Psr7Server\ServerRequestCreator;
use Psr\Log\LoggerInterface;

/**
 * Builds the Kernel a service's public/index.php runs, from its router and messages: the
 * service's handlers, then its clients (ServiceClient: the gateway's, the browser's and its
 * own), the other requests sent to the emulator (EmulatorRedirect).
 *
 * Each with...() changes one thing. The context has no default: build() needs its key
 * (withContextKey()), or to be told it isn't signed (withUnsignedContext()). Nor has the
 * service's URL: build() needs it (withServiceUrl()), or to be told to take it from the
 * request (withServiceUrlFromRequest()).
 */
final readonly class KernelBuilder
{
    /**
     * @param ServiceWiring $serviceWiring what the Service is wired from
     * @param HandlerWiring $handlerWiring what the handler of the requests is wired from
     * @param CombinedLogger $logger where every part logs: each logger given (withLogger())
     */
    private function __construct(
        private ServiceWiring $serviceWiring,
        private HandlerWiring $handlerWiring,
        private CombinedLogger $logger,
    ) {}

    /**
     * @param Messages $messages the service's, e.g. its messages.xml over MessagesXmlParser::defaults()
     */
    public static function for(Router $router, Messages $messages): self
    {
        $serviceWiring = new ServiceWiring($router, $messages);

        return (new self($serviceWiring, new HandlerWiring(), CombinedLogger::none()))
            ->withClient(ServiceClient::gateway())
            ->withClient($serviceWiring->webClient(new HtmlFont()));
    }

    /**
     * A logger where connections, disconnections, errors and the handler of each request are
     * logged: each logger given receives everything, in the order they are given (e.g. a file
     * and an alert); without any, nothing is logged
     */
    public function withLogger(LoggerInterface $logger): self
    {
        return new self($this->serviceWiring, $this->handlerWiring, $this->logger->with($logger));
    }

    /**
     * The secret key signing the context (HmacContextSigner), so that it can't be forged, e.g.
     * read from the environment; '' is no key, which build() refuses. A key under
     * HmacContextSigner::MIN_KEY_LENGTH bytes (32) can be guessed from a signed context:
     * build() logs a warning. Each service needs its own: two services signing with the same
     * key accept each other's contexts
     */
    public function withContextKey(#[\SensitiveParameter] string $key): self
    {
        return $this->withServiceWiring($this->serviceWiring->withSigning(
            $key === '' ? null : new KeyContextSigning($key),
        ));
    }

    /**
     * The context isn't signed, instead of a key (withContextKey()): a user can forge it, to
     * go to any route's state with any parameters. For local development: each request logs a
     * warning
     */
    public function withUnsignedContext(): self
    {
        return $this->withServiceWiring($this->serviceWiring->withSigning(new NoContextSigning()));
    }

    /**
     * The seconds a signed context is valid for (HmacContextSigner), instead of
     * HmacContextSigner::LIFETIME (4 hours): past it, a context sent back gets the error
     * response. Each response signs its context again, so it bounds the time between two
     * requests of a session, and how long a context can be sent again. An unsigned context
     * (withUnsignedContext()) doesn't expire. Under a second or over a year
     * (HmacContextSigner::MAX_LIFETIME), with a key, makes build() throw
     */
    public function withContextLifetime(int $seconds): self
    {
        return $this->withServiceWiring($this->serviceWiring->withContextLifetime($seconds));
    }

    /**
     * The public URL of the service (ServiceUrl), e.g. read from the environment
     * (SERVICE_URL): the scheme and host of its URLs (the gateway's next URL, the emulator's
     * and the HTML client's), whatever the request's Host header says; '' is no URL, which
     * build() refuses
     *
     * @param string $serviceUrl scheme and host, e.g. https://minitel.example.org
     *
     * @throws InvalidValueException for a URL that isn't a scheme and a host
     */
    public function withServiceUrl(string $serviceUrl): self
    {
        return $this->withHandlerWiring($this->handlerWiring->withUrlSource(
            $serviceUrl === '' ? null : new GivenServiceUrl(new ServiceUrl($serviceUrl)),
        ));
    }

    /**
     * The scheme and host of the service's URLs are taken from each request (RequestOrigin),
     * instead of its URL (withServiceUrl()): the host from its Host header, which a client can
     * set to any host, to have the gateway sent elsewhere. For local development, where the
     * gateway and browsers reach the service at different hosts: each request logs a warning
     *
     * @param string $trustedProxies the reverse proxies whose X-Forwarded-Proto is believed,
     *                               by IP addresses or ranges separated by commas, e.g. read
     *                               from the environment (TRUSTED_PROXIES)
     *
     * @throws InvalidValueException for a trusted proxy that isn't an IP address or range
     */
    public function withServiceUrlFromRequest(string $trustedProxies = ''): self
    {
        return $this->withHandlerWiring($this->handlerWiring->withUrlSource(new ServiceUrlFromRequest(
            new RequestOrigin($trustedProxies),
        )));
    }

    /**
     * The emulator browsers are sent to (e.g. the local stack's)
     */
    public function withEmulator(EmulatorConfig $emulator): self
    {
        return $this->withHandlerWiring($this->handlerWiring->withEmulator($emulator));
    }

    /**
     * A handler of the service (e.g. an API, a health check), tried before the framework's, in
     * the order they are added
     */
    public function withHandler(ConditionalRequestHandler $handler): self
    {
        return $this->withHandlerWiring($this->handlerWiring->withHandler($handler));
    }

    /**
     * A client the service is run through, for the requests its matcher matches (e.g. another
     * terminal's), tried after the service's handlers, and after the framework's clients
     * (gateway, then web) in the order they are added. A client named like one already given
     * replaces it, in its place: the framework's too
     */
    public function withClient(ServiceClient $client): self
    {
        return $this->withHandlerWiring($this->handlerWiring->withClient($client));
    }

    /**
     * The client of this name is taken out, with its resources (e.g. web, and its font, for a
     * service only for the Minitel): the requests it took go to the next handler or client
     * that matches them, or to the emulator. A client given again after it
     * (withClient(), withFont()) is tried last
     *
     * @throws InvalidValueException if no client has this name (e.g. misspelt, or already
     *                               taken out), rather than leave it served
     */
    public function withoutClient(string $name): self
    {
        return $this->withHandlerWiring($this->handlerWiring->withoutClient($name));
    }

    /**
     * Page changes (ChangePage) allowed in one request, more being taken as controllers
     * changing to each other endlessly (Sessions); 0 forbids them, and a negative number
     * makes build() throw
     */
    public function withMaxPageChanges(int $maxPageChanges): self
    {
        return $this->withServiceWiring($this->serviceWiring->withMaxPageChanges($maxPageChanges));
    }

    /**
     * The TrueType font of the HTML client's screen (HtmlFont), instead of the Minitel font of
     * the framework: the browsers' client (ServiceClient::web()) with this font replaces the
     * client named web (or is tried last, if it was taken out: withoutClient()), and serves it
     * at the same URL (fonts/Minitel.ttf next to the script).
     * Checked here, at startup, as HtmlFont only reads it when a browser asks for it
     *
     * @throws InvalidValueException if the font file can't be read
     */
    public function withFont(string $fontFile): self
    {
        if (!is_file($fontFile) || !is_readable($fontFile)) {
            throw new InvalidValueException("Font file not found: {$fontFile}");
        }

        return $this->withClient($this->serviceWiring->webClient(new HtmlFont($fontFile)));
    }

    /**
     * @throws \LogicException without a key signing the context, nor withUnsignedContext(), or
     *                         without the service's URL, nor withServiceUrlFromRequest()
     * @throws MessagesException if the messages miss some of the framework's
     * @throws InvalidValueException if the max page changes are negative (Sessions), or the
     *                               context's lifetime under a second or over a year with a key
     */
    public function build(): Kernel
    {
        $signer = $this->signer();
        $service = $this->serviceWiring->wired($signer, $this->logger)->service;
        $origin = $this->handlerWiring->chosenOrigin($this->logger) ?? throw new \LogicException(
            'No URL of the service: give it (withServiceUrl()), or say it is taken from the request (withServiceUrlFromRequest())',
        );
        $psr17 = new Psr17Factory();

        return new Kernel(
            $this->handlerWiring->handler($service, $signer, $origin, $this->logger),
            new ServerRequestCreator($psr17, $psr17, $psr17, $psr17),
            new ResponseEmitter(),
        );
    }

    /**
     * The Service the Kernel runs (build()), and the serializer of its contexts, to run it
     * without HTTP: e.g. in a functional test (ServiceTester) or a worker. It needs no URL of
     * the service, which only the clients use
     *
     * @throws \LogicException without a key signing the context, nor withUnsignedContext()
     * @throws MessagesException if the messages miss some of the framework's
     * @throws InvalidValueException if the max page changes are negative (Sessions), or the
     *                               context's lifetime under a second or over a year with a key
     */
    public function buildService(): WiredService
    {
        return $this->serviceWiring->wired($this->signer(), $this->logger);
    }

    /**
     * The signer the service chose for its context, which its clients are given too
     * (ServiceClient::handlersFor())
     *
     * @throws \LogicException without a key signing the context, nor withUnsignedContext()
     * @throws InvalidValueException if the context's lifetime is under a second or over a year,
     *                               with a key
     */
    private function signer(): ContextSigner
    {
        return (
            $this->serviceWiring->chosenSigner($this->logger) ?? throw new \LogicException(
                'No key signing the context: give one (withContextKey()), or say it is not signed (withUnsignedContext())',
            )
        );
    }

    /**
     * This builder, the Service wired from serviceWiring
     */
    private function withServiceWiring(ServiceWiring $serviceWiring): self
    {
        return new self($serviceWiring, $this->handlerWiring, $this->logger);
    }

    /**
     * This builder, the handler of the requests wired from handlerWiring
     */
    private function withHandlerWiring(HandlerWiring $handlerWiring): self
    {
        return new self($this->serviceWiring, $handlerWiring, $this->logger);
    }
}
