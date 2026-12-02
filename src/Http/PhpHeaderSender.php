<?php

declare(strict_types=1);

namespace MiniPaviService\Http;

/**
 * Sends the headers with PHP's header(), to the web server PHP runs in
 */
final readonly class PhpHeaderSender implements HeaderSender
{
    public function replace(string $name, string $value): void
    {
        header("{$name}: {$value}", replace: true);
    }

    public function add(string $name, string $value): void
    {
        header("{$name}: {$value}", replace: false);
    }
}
