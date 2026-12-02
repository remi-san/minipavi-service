<?php

declare(strict_types=1);

namespace MiniPaviService\Http;

use MiniPaviService\Client\Html\HtmlClient;
use MiniPaviService\Client\Html\HtmlForm;
use MiniPaviService\Client\Html\HtmlRenderer;
use MiniPaviService\Client\MiniPavi\MiniPaviClient;
use MiniPaviService\Client\MiniPavi\MiniPaviCliGateway;
use MiniPaviService\Core\Context\ContextSerializer;
use MiniPaviService\Core\Context\Signing\ContextSigner;
use MiniPaviService\Core\Context\Signing\HmacContextSigner;
use MiniPaviService\Core\Context\Signing\UnsignedContext;
use MiniPaviService\Core\Routing\Router;
use MiniPaviService\Core\Service;
use MiniPaviService\Core\Sessions;
use MiniPaviService\Http\Dispatch\ConditionalRequestHandler;
use MiniPaviService\Http\Dispatch\Dispatcher;
use MiniPaviService\Http\Dispatch\FromMiniPaviGateway;
use MiniPaviService\Http\Dispatch\QueryParameterEquals;
use MiniPaviService\Http\Emulator\EmulatorConfig;
use MiniPaviService\Http\Emulator\EmulatorRedirect;
use MiniPaviService\Http\Url\RequestUrl;
use MiniPaviService\Http\Url\WithUrls;
use MiniPaviService\InvalidValueException;
use MiniPaviService\Message\Messages;
use MiniPaviService\Message\MessagesException;
use MiniPaviService\Message\MessagesXmlParser;
use Nyholm\Psr7\Factory\Psr17Factory;
use Nyholm\Psr7Server\ServerRequestCreator;
use Psr\Http\Server\RequestHandlerInterface;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;

/**
 * Builds the Kernel a service's public/index.php runs, from its router and messages, with the
 * framework's wiring: the gateway's requests run the service with MiniPaviClient, browsers
 * asking ?web=true with HtmlClient, and the others are sent to the emulator (EmulatorRedirect);
 * the URLs are computed by WithUrls, the request created with nyholm/psr7-server.
 *
 * Each with...() gives a builder changing one thing; the defaults: no logger, the request's URL
 * as it comes, the minipavi.fr emulator and gateway, no other handler, Service's maximum of page
 * changes, and the Minitel font of the HTML client. The context has no default: build() needs a
 * key signing it (withContextKey()), or to be told it isn't signed (withUnsignedContext()).
 */
final readonly class KernelBuilder
{
    /**
     * @param string $contextKey key signing the context (HmacContextSigner); '': none
     * @param bool $unsignedContext whether the context isn't signed, without a key
     * @param list<ConditionalRequestHandler> $handlers the service's, tried first
     */
    private function __construct(
        private Router $router,
        private Messages $messages,
        private LoggerInterface $logger,
        private string $contextKey,
        private bool $unsignedContext,
        private RequestUrl $requestUrl,
        private EmulatorConfig $emulator,
        private array $handlers,
        private int $maxPageChanges,
        private string $fontFile,
    ) {}

    /**
     * @param Messages $messages the service's, e.g. its messages.xml over MessagesXmlParser::defaults()
     */
    public static function for(Router $router, Messages $messages): self
    {
        return new self(
            $router,
            $messages,
            new NullLogger(),
            contextKey: '',
            unsignedContext: false,
            requestUrl: new RequestUrl(),
            emulator: new EmulatorConfig(),
            handlers: [],
            maxPageChanges: Sessions::MAX_PAGE_CHANGES,
            fontFile: HtmlRenderer::MINITEL_FONT,
        );
    }

    /**
     * Where connections, disconnections, errors and the handler of each request are logged
     */
    public function withLogger(LoggerInterface $logger): self
    {
        return $this->with(logger: $logger);
    }

    /**
     * The secret key signing the context (HmacContextSigner), so that it can't be forged, e.g.
     * read from the environment; '' is no key, which build() refuses
     */
    public function withContextKey(#[\SensitiveParameter] string $key): self
    {
        return $this->with(contextKey: $key, unsignedContext: false);
    }

    /**
     * The context isn't signed, instead of a key (withContextKey()): a user can forge it, to
     * go to any route's state with any parameters. For local development: each request logs a
     * warning
     */
    public function withUnsignedContext(): self
    {
        return $this->with(contextKey: '', unsignedContext: true);
    }

    /**
     * How the service's URLs are computed (e.g. behind a reverse proxy)
     */
    public function withRequestUrl(RequestUrl $requestUrl): self
    {
        return $this->with(requestUrl: $requestUrl);
    }

    /**
     * The emulator browsers are sent to (e.g. the local stack's)
     */
    public function withEmulator(EmulatorConfig $emulator): self
    {
        return $this->with(emulator: $emulator);
    }

    /**
     * A handler of the service (e.g. an API, a health check), tried before the framework's, in
     * the order they are added
     */
    public function withHandler(ConditionalRequestHandler $handler): self
    {
        return $this->with(handlers: [...$this->handlers, $handler]);
    }

    /**
     * Page changes (ChangePage) allowed in one request, more being taken as controllers
     * changing to each other endlessly (Sessions); 0 forbids them, and a negative number
     * makes build() throw
     */
    public function withMaxPageChanges(int $maxPageChanges): self
    {
        return $this->with(maxPageChanges: $maxPageChanges);
    }

    /**
     * The TrueType font of the HTML client's screen (HtmlRenderer), instead of the Minitel font
     * of the framework. Checked here, as HtmlRenderer only reads it for each browser's request
     *
     * @throws InvalidValueException if the font file can't be read
     */
    public function withFont(string $fontFile): self
    {
        if (!is_file($fontFile) || !is_readable($fontFile)) {
            throw new InvalidValueException("Font file not found: {$fontFile}");
        }

        return $this->with(fontFile: $fontFile);
    }

    /**
     * A copy with the values given, the others as they are: what each with...() changes. Null
     * means "not given", so this can't set an option back to null: a nullable option would
     * need its own copy
     *
     * @param ?list<ConditionalRequestHandler> $handlers
     */
    private function with(
        ?LoggerInterface $logger = null,
        #[\SensitiveParameter]
        ?string $contextKey = null,
        ?bool $unsignedContext = null,
        ?RequestUrl $requestUrl = null,
        ?EmulatorConfig $emulator = null,
        ?array $handlers = null,
        ?int $maxPageChanges = null,
        ?string $fontFile = null,
    ): self {
        return new self(
            $this->router,
            $this->messages,
            $logger ?? $this->logger,
            $contextKey ?? $this->contextKey,
            $unsignedContext ?? $this->unsignedContext,
            $requestUrl ?? $this->requestUrl,
            $emulator ?? $this->emulator,
            $handlers ?? $this->handlers,
            $maxPageChanges ?? $this->maxPageChanges,
            $fontFile ?? $this->fontFile,
        );
    }

    /**
     * @throws \LogicException without a key signing the context, nor withUnsignedContext()
     * @throws MessagesException if the messages miss some of the framework's
     * @throws InvalidValueException if the max page changes are negative (Sessions)
     */
    public function build(): Kernel
    {
        $psr17 = new Psr17Factory();

        return new Kernel(
            $this->handler(),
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
        return $this->wire($this->chosenSigner() ?? $signer);
    }

    /**
     * What the Kernel has handle the request: WithUrls, then the Dispatcher
     *
     * @throws \LogicException without a key signing the context, nor withUnsignedContext()
     * @throws MessagesException if the messages miss some of the framework's
     * @throws InvalidValueException if the max page changes are negative (Sessions)
     */
    private function handler(): RequestHandlerInterface
    {
        $service = $this->wire($this->signer())->service;

        return new WithUrls(
            new Dispatcher(
                [
                    ...$this->handlers,
                    new ConditionalRequestHandler(
                        'gateway',
                        new FromMiniPaviGateway(),
                        new ServiceRunner($service, new MiniPaviClient(new MiniPaviCliGateway()), $this->logger),
                    ),
                    new ConditionalRequestHandler(
                        'web',
                        new QueryParameterEquals('web', 'true'),
                        new ServiceRunner(
                            $service,
                            new HtmlClient(
                                new HtmlForm(new HtmlRenderer($this->fontFile), $this->messages),
                                $this->messages,
                            ),
                            $this->logger,
                        ),
                    ),
                ],
                new EmulatorRedirect($this->emulator, $this->logger),
                $this->logger,
            ),
            $this->requestUrl,
        );
    }

    /**
     * The Service, with the serializer of its contexts signing them with this signer
     *
     * @throws MessagesException if the messages miss some of the framework's
     * @throws InvalidValueException if the max page changes are negative (Sessions)
     */
    private function wire(ContextSigner $signer): WiredService
    {
        $serializer = new ContextSerializer($this->router, $signer);

        return new WiredService(
            new Service(
                new Sessions($serializer, $this->router, $this->maxPageChanges),
                $this->messages,
                $this->logger,
            ),
            $serializer,
        );
    }

    /**
     * The signer the service chose
     *
     * @throws \LogicException without a key signing the context, nor withUnsignedContext()
     */
    private function signer(): ContextSigner
    {
        return $this->chosenSigner() ?? throw new \LogicException(
            'No key signing the context: give one (withContextKey()), or say it is not signed (withUnsignedContext())',
        );
    }

    /**
     * The signer the service chose: with its key, or none (UnsignedContext, logging a
     * warning); null if it chose neither
     */
    private function chosenSigner(): ?ContextSigner
    {
        if ($this->contextKey !== '') {
            return new HmacContextSigner($this->contextKey);
        }
        if (!$this->unsignedContext) {
            return null;
        }
        $this->logger->warning('The context is not signed: it can be forged');

        return new UnsignedContext();
    }
}
