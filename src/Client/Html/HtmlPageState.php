<?php

declare(strict_types=1);

namespace MiniPaviService\Client\Html;

use MiniPaviService\Vdt\Vdt;

/**
 * What the page of HtmlClient posted back with a key: the screen it showed (the response is
 * drawn over it), and its input (restored when leaving the service is blocked)
 */
final readonly class HtmlPageState
{
    /**
     * @param ?HtmlInput $input input of the page; null: none
     */
    public function __construct(
        public Vdt $screen = new Vdt(),
        public ?HtmlInput $input = null,
    ) {}
}
