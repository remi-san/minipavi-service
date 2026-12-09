<?php

declare(strict_types=1);

namespace MiniPaviService\Client\Html;

use MiniPaviService\Vdt\Vdt;

/**
 * A page of HtmlClient, as it posts it back with a key: the screen it showed (the response is
 * drawn over it), its input, and the context of the response it showed (all restored when
 * leaving the service is blocked)
 */
final readonly class HtmlPageState
{
    /**
     * @param ?HtmlInput $input input of the page; null: none
     * @param string $context context of the response the page showed, as it was given
     */
    public function __construct(
        public Vdt $screen = new Vdt(),
        public ?HtmlInput $input = null,
        public string $context = '',
    ) {}
}
