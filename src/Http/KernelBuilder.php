<?php

declare(strict_types=1);

namespace MiniPaviService\Http;

use MiniPaviService\Client\Html\HtmlRenderer;
use MiniPaviService\Core\Context\Signing\ContextSigner;
use MiniPaviService\Core\Routing\Router;
use MiniPaviService\Core\Sessions;
use MiniPaviService\Http\Dispatch\ConditionalRequestHandler;
use MiniPaviService\Http\Emulator\EmulatorConfig;
use MiniPaviService\Http\Url\RequestUrl;
use MiniPaviService\InvalidValueException;
use MiniPaviService\Message\Messages;
use MiniPaviService\Message\MessagesException;
use MiniPaviService\Message\MessagesXmlParser;
use Nyholm\Psr7\Factory\Psr17Factory;
use Nyholm\Psr7Server\ServerRequestCreator;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;

/**
 * Builds the Kernel a service's public/index.php runs, from its router and messages, with the
 * framework's wiring: the service's handlers first, then its clients (ServiceClient), each
 * running the service for its requests: the framework's, the gateway's requests with
 * MiniPaviClient and browsers asking ?web=true with HtmlClient, and those the service adds;
 * the others are sent to the emulator (EmulatorRedirect). The URLs are computed by WithUrls,
 * the request created with nyholm/psr7-server.
 *
 * Each with...() gives a builder changing one thing; the defaults: no logger, the request's URL
 * as it comes, the minipavi.fr emulator and gateway, no other handler, the framework's clients
 * (with the Minitel font in the HTML client), and Service's maximum of page changes. The
 * context has no default: build() needs a key signing it (withContextKey()), or to be told it
 * isn't signed (withUnsignedContext()). The Service is wired from a ServiceWiring, the handler
 * of the requests around it from a HandlerWiring.
 */
final readonly class KernelBuilder
{
    /**
     * @param ServiceWiring $service what the Service is wired from
     * @param HandlerWiring $handler what the handler of the requests is wired from
     * @param LoggerInterface $logger where every part logs
     */
    private function __construct(
        private ServiceWiring $service,
        private HandlerWiring $handler,
        private LoggerInterface $logger,
    ) {}

    /**
     * @param Messages $messages the service's, e.g. its messages.xml over MessagesXmlParser::defaults()
     */
    public static function for(Router $router, Messages $messages): self
    {
        $service = new ServiceWiring($router, $messages);

        return (new self($service, new HandlerWiring(), new NullLogger()))
            ->withClient(ServiceClient::gateway())
            ->withClient($service->webClient(HtmlRenderer::MINITEL_FONT));
    }

    /**
     * Where connections, disconnections, errors and the handler of each request are logged
     */
    public function withLogger(LoggerInterface $logger): self
    {
        return new self($this->service, $this->handler, $logger);
    }

    /**
     * The secret key signing the context (HmacContextSigner), so that it can't be forged, e.g.
     * read from the environment; '' is no key, which build() refuses
     */
    public function withContextKey(#[\SensitiveParameter] string $key): self
    {
        return $this->withService($this->service->withSigning($key === '' ? null : new KeyContextSigning($key)));
    }

    /**
     * The context isn't signed, instead of a key (withContextKey()): a user can forge it, to
     * go to any route's state with any parameters. For local development: each request logs a
     * warning
     */
    public function withUnsignedContext(): self
    {
        return $this->withService($this->service->withSigning(new NoContextSigning()));
    }

    /**
     * How the service's URLs are computed (e.g. behind a reverse proxy)
     */
    public function withRequestUrl(RequestUrl $requestUrl): self
    {
        return $this->withHandlerWiring($this->handler->withRequestUrl($requestUrl));
    }

    /**
     * The emulator browsers are sent to (e.g. the local stack's)
     */
    public function withEmulator(EmulatorConfig $emulator): self
    {
        return $this->withHandlerWiring($this->handler->withEmulator($emulator));
    }

    /**
     * A handler of the service (e.g. an API, a health check), tried before the framework's, in
     * the order they are added
     */
    public function withHandler(ConditionalRequestHandler $handler): self
    {
        return $this->withHandlerWiring($this->handler->withHandler($handler));
    }

    /**
     * A client the service is run through, for the requests its matcher matches (e.g. another
     * terminal's), tried after the service's handlers, and after the framework's clients
     * (gateway, then web) in the order they are added. A client named like one already given
     * replaces it, in its place: the framework's too
     */
    public function withClient(ServiceClient $client): self
    {
        return $this->withHandlerWiring($this->handler->withClient($client));
    }

    /**
     * Page changes (ChangePage) allowed in one request, more being taken as controllers
     * changing to each other endlessly (Sessions); 0 forbids them, and a negative number
     * makes build() throw
     */
    public function withMaxPageChanges(int $maxPageChanges): self
    {
        return $this->withService($this->service->withMaxPageChanges($maxPageChanges));
    }

    /**
     * The TrueType font of the HTML client's screen (HtmlRenderer), instead of the Minitel font
     * of the framework: the browsers' client (ServiceClient::web()) with this font replaces the
     * client named web. Checked here, as HtmlRenderer only reads it for each browser's request
     *
     * @throws InvalidValueException if the font file can't be read
     */
    public function withFont(string $fontFile): self
    {
        if (!is_file($fontFile) || !is_readable($fontFile)) {
            throw new InvalidValueException("Font file not found: {$fontFile}");
        }

        return $this->withClient($this->service->webClient($fontFile));
    }

    /**
     * @throws \LogicException without a key signing the context, nor withUnsignedContext()
     * @throws MessagesException if the messages miss some of the framework's
     * @throws InvalidValueException if the max page changes are negative (Sessions)
     */
    public function build(): Kernel
    {
        $signer = $this->service->chosenSigner($this->logger) ?? throw new \LogicException(
            'No key signing the context: give one (withContextKey()), or say it is not signed (withUnsignedContext())',
        );
        $psr17 = new Psr17Factory();

        return new Kernel(
            $this->handler->handler($this->service->wired($signer, $this->logger)->service, $this->logger),
            new ServerRequestCreator($psr17, $psr17, $psr17, $psr17),
            new ResponseEmitter(),
        );
    }

    /**
     * The Service the Kernel runs, wired as build() does, and the serializer of its contexts:
     * for ServiceTester, which runs it without HTTP. Without a key signing the context, nor
     * withUnsignedContext(), it signs the context with $signer instead of throwing
     *
     * @param ContextSigner $signer signs the context when the service gives neither, e.g.
     *                              UnsignedContext
     *
     * @throws MessagesException if the messages miss some of the framework's
     * @throws InvalidValueException if the max page changes are negative (Sessions)
     */
    public function wiredService(ContextSigner $signer): WiredService
    {
        return $this->service->wired($this->service->chosenSigner($this->logger) ?? $signer, $this->logger);
    }

    /**
     * This builder, the Service wired from service
     */
    private function withService(ServiceWiring $service): self
    {
        return new self($service, $this->handler, $this->logger);
    }

    /**
     * This builder, the handler of the requests wired from handler
     */
    private function withHandlerWiring(HandlerWiring $handler): self
    {
        return new self($this->service, $handler, $this->logger);
    }
}
