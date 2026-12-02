<?php

declare(strict_types=1);

namespace MiniPaviService\Http;

use Psr\Http\Message\ResponseInterface;

/**
 * Sends a PSR-7 response to the client of the web server: its status, its headers, then its
 * body. With the Kernel reading the request, the only place writing headers (through its
 * HeaderSender) and output (what MiniPaviCli writes for the gateway is captured by
 * MiniPaviCliGateway).
 */
final readonly class ResponseEmitter
{
    // Bytes of the body written at a time
    private const CHUNK = 8192;

    /**
     * @param HeaderSender $headers sends the headers of the response: with PHP's header() by
     *                              default
     */
    public function __construct(
        private HeaderSender $headers = new PhpHeaderSender(),
    ) {}

    /**
     * @throws \LogicException if output was already sent: the status and headers can't be
     */
    public function emit(ResponseInterface $response): void
    {
        // Set by headers_sent()
        $file = null;
        $line = null;
        if (headers_sent($file, $line)) {
            throw new \LogicException("Cannot send the response: output already started at {$file}:{$line}");
        }

        http_response_code($response->getStatusCode());
        foreach ($response->getHeaders() as $key => $values) {
            // An int key for a numeric name
            $name = (string) $key;
            // Each value of a header on its own line (e.g. Set-Cookie): the first one replacing
            // what PHP set (e.g. its Content-Type)
            foreach ($values as $i => $value) {
                if ($i === 0) {
                    $this->headers->replace($name, $value);
                    continue;
                }
                $this->headers->add($name, $value);
            }
        }

        $body = $response->getBody();
        if ($body->isSeekable()) {
            $body->rewind();
        }
        while (!$body->eof()) {
            echo $body->read(self::CHUNK);
        }
    }
}
