<?php

declare(strict_types=1);

namespace MiniPaviService\Client\Html;

use MiniPaviService\Gateway\GatewayResponse;
use MiniPaviService\Vdt\Vdt;

/**
 * A page of HtmlClient, as it posts it back with a key: the screen it showed (the response is
 * drawn over it), its input, the context and the lines typed the gateway would have kept (all
 * restored when leaving the service is blocked)
 */
final readonly class HtmlPageState
{
    /**
     * @param ?HtmlInput $input input of the page; null: none
     * @param string $context context of the last response with one, as the gateway keeps it
     * @param list<string> $lines lines typed in the last input, which the gateway keeps until
     *                            the next one and sends with each key (MiniPavi 1.6.1: only an
     *                            input command empties them): those of the page's input once
     *                            posted
     */
    public function __construct(
        public Vdt $screen = new Vdt(),
        public ?HtmlInput $input = null,
        public string $context = '',
        public array $lines = [],
    ) {}

    /**
     * The page showing a response with its input (null: none): the response's screen drawn
     * over this one, as the Minitel showed it when the key was pressed (its input as the lines
     * were typed in it: HtmlInput::drawn()), the context the gateway keeps after it
     * (GatewayResponse::contextKept()), this page's when the response has none, and this
     * page's lines, which the gateway still has
     */
    public function after(GatewayResponse $response, ?HtmlInput $input = null): self
    {
        return new self(
            $this->screen->append($this->input?->drawn($this->lines) ?? new Vdt(), $response->vdt),
            $input,
            $response->contextKept($this->context),
            $this->lines,
        );
    }

    /**
     * This page, with more drawn over its screen (e.g. a message on line 0)
     */
    public function withDrawn(Vdt $drawn): self
    {
        return new self($this->screen->append($drawn), $this->input, $this->context, $this->lines);
    }
}
