<?php

declare(strict_types=1);

namespace MiniPaviService\Client\Html;

use MiniPaviService\Gateway\GatewayResponse;
use MiniPaviService\Vdt\Vdt;

/**
 * A page of HtmlClient, as it posts it back with a key: the screen it showed (the response is
 * drawn over it), its input, and the context the gateway would have kept (all restored when
 * leaving the service is blocked)
 */
final readonly class HtmlPageState
{
    /**
     * @param ?HtmlInput $input input of the page; null: none
     * @param string $context context of the last response with one, as the gateway keeps it
     */
    public function __construct(
        public Vdt $screen = new Vdt(),
        public ?HtmlInput $input = null,
        public string $context = '',
    ) {}

    /**
     * The page showing a response with its input (null: none): the response's screen drawn
     * over this one, and the context the gateway keeps after it
     * (GatewayResponse::contextKept()), this page's when the response has none
     */
    public function after(GatewayResponse $response, ?HtmlInput $input = null): self
    {
        return new self($this->screen->append($response->vdt), $input, $response->contextKept($this->context));
    }

    /**
     * This page, with more drawn over its screen (e.g. a message on line 0)
     */
    public function withDrawn(Vdt $drawn): self
    {
        return new self($this->screen->append($drawn), $this->input, $this->context);
    }
}
