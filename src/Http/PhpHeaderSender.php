<?php

declare(strict_types=1);

namespace MiniPaviService\Http;

/**
 * Sends the status and the headers with PHP's http_response_code() and header(), to the web
 * server PHP runs in; output started as headers_sent() says
 */
final readonly class PhpHeaderSender implements HeaderSender
{
    public function outputStartedAt(): ?string
    {
        // Set by headers_sent()
        $file = null;
        $line = null;

        return headers_sent($file, $line) ? "{$file}:{$line}" : null;
    }

    public function status(int $code): void
    {
        http_response_code($code);
    }

    public function replace(string $name, string $value): void
    {
        header(self::line($name, $value), replace: true);
    }

    public function add(string $name, string $value): void
    {
        header(self::line($name, $value), replace: false);
    }

    /**
     * The header line PHP's header() takes, name: value
     */
    private static function line(string $name, string $value): string
    {
        return "{$name}: {$value}";
    }
}
