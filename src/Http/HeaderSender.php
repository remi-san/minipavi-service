<?php

declare(strict_types=1);

namespace MiniPaviService\Http;

/**
 * Sends the headers of a response to the client of the web server, a line name: value at a
 * time, for ResponseEmitter: PhpHeaderSender with PHP's header()
 */
interface HeaderSender
{
    /**
     * Sends a header line, replacing the lines of that name sent before (e.g. PHP's own
     * Content-Type)
     */
    public function replace(string $name, string $value): void;

    /**
     * Sends another line of a header, keeping those of that name sent before: another value
     * of a header with several (e.g. Set-Cookie)
     */
    public function add(string $name, string $value): void;
}
