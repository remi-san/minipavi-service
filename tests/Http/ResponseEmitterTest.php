<?php

declare(strict_types=1);

namespace MiniPaviService\Tests\Http;

use MiniPaviService\Http\ResponseEmitter;
use MiniPaviService\Tests\Support\Http\MemoryHeaders;
use Nyholm\Psr7\Response;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;

/**
 * In separate processes: the status can only be set before any output. The headers are kept
 * by MemoryHeaders: PHP's command line keeps none (headers_list() is empty there). PHPUnit
 * buffers the output (so the refusal after output started can't be reached): checked in the
 * stack.
 */
#[CoversClass(ResponseEmitter::class)]
final class ResponseEmitterTest extends TestCase
{
    #[RunInSeparateProcess]
    public function testSendsTheStatusTheHeadersThenTheBody(): void
    {
        $headers = new MemoryHeaders();

        ob_start();
        try {
            (new ResponseEmitter($headers))->emit(new Response(302, ['Location' => 'http://emulator/'], 'moved'));
        } finally {
            $output = (string) ob_get_clean();
        }

        self::assertSame(302, http_response_code());
        self::assertSame(['replace Location: http://emulator/'], $headers->sent);
        self::assertSame('moved', $output);
    }

    /**
     * Each value of a header on its own line: the first one replacing the line of that name
     * sent before (e.g. PHP's own Content-Type), the others added to it
     */
    #[RunInSeparateProcess]
    public function testSendsEachValueOfAHeaderOnItsOwnLine(): void
    {
        $headers = new MemoryHeaders();

        ob_start();
        try {
            (new ResponseEmitter($headers))->emit(new Response(200, [
                'Content-Type' => 'application/json',
                'Set-Cookie' => ['a=1', 'b=2'],
            ]));
        } finally {
            ob_end_clean();
        }

        self::assertSame(
            [
                'replace Content-Type: application/json',
                'replace Set-Cookie: a=1',
                'add Set-Cookie: b=2',
            ],
            $headers->sent,
        );
    }

    /**
     * A numeric name is an int key of the response's headers
     */
    #[RunInSeparateProcess]
    public function testSendsAHeaderWithANumericName(): void
    {
        $headers = new MemoryHeaders();

        ob_start();
        try {
            (new ResponseEmitter($headers))->emit(new Response(200, ['1' => 'one']));
        } finally {
            ob_end_clean();
        }

        self::assertSame(['replace 1: one'], $headers->sent);
    }

    /**
     * Without a Location header: PHP would set 302 for it
     */
    #[RunInSeparateProcess]
    public function testSendsTheStatusOfTheResponse(): void
    {
        ob_start();
        try {
            (new ResponseEmitter())->emit(new Response(404, [], 'missing'));
        } finally {
            ob_end_clean();
        }

        self::assertSame(404, http_response_code());
    }

    #[RunInSeparateProcess]
    public function testSendsALongBodyWhole(): void
    {
        $body = str_repeat('0123456789', times: 2000);
        $response = new Response(200, [], $body);
        // Already read once: sent from its start
        (string) $response->getBody();

        ob_start();
        try {
            (new ResponseEmitter())->emit($response);
        } finally {
            $output = (string) ob_get_clean();
        }

        self::assertSame($body, $output);
    }
}
