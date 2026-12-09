<?php

declare(strict_types=1);

namespace MiniPaviService\Client\Html;

use MiniPaviService\Minitel\FunctionKey;

/**
 * What the page of HtmlClient posted back (HtmlForm::read()): the key pressed, the lines typed,
 * and that page as it was, with the context the gateway would have kept (HtmlPageState)
 */
final readonly class PostedForm
{
    /**
     * @param list<string> $content lines typed, one per input of the field
     */
    public function __construct(
        public FunctionKey $key,
        public array $content,
        public HtmlPageState $page,
    ) {}
}
