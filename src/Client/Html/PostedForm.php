<?php

declare(strict_types=1);

namespace MiniPaviService\Client\Html;

use MiniPaviService\Minitel\FunctionKey;

/**
 * What the page of HtmlClient posted back (HtmlForm::read()): the key pressed, and that page as
 * it was, with the lines typed and the context the gateway would have kept (HtmlPageState)
 */
final readonly class PostedForm
{
    public function __construct(
        public FunctionKey $key,
        public HtmlPageState $page,
    ) {}
}
