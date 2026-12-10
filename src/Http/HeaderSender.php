<?php

declare(strict_types=1);

namespace MiniPaviService\Http;

/**
 * Sends the status and the headers of a response to the client of the web server, a line
 * name: value at a time, for ResponseEmitter, and says whether output started, after which
 * they can't be: PhpHeaderSender with PHP's functions
 */
interface HeaderSender
{
    /**
     * Where output started (file:line), after which the status and the headers can't be sent;
     * null if it didn't
     */
    public function outputStartedAt(): ?string;

    /**
     * Sends the status code of the response
     */
    public function status(int $code): void;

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
