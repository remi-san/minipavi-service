<?php

declare(strict_types=1);

namespace MiniPaviService\Tests\Http;

use MiniPaviService\Http\ResponseEmitter;
use MiniPaviService\Tests\Support\Http\MemoryHeaders;
use Nyholm\Psr7\Response;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The status and the headers are kept by MemoryHeaders (PHP's, PhpHeaderSender, in
 * PhpHeaderSenderTest), the body is the output
 */
#[CoversClass(ResponseEmitter::class)]
final class ResponseEmitterTest extends TestCase
{
    public function testSendsTheStatusTheHeadersThenTheBody(): void
    {
        $headers = new MemoryHeaders();

        $output = self::emitted(
            new ResponseEmitter($headers),
            new Response(302, ['Location' => 'http://emulator/'], 'moved'),
        );

        self::assertSame(['status 302', 'replace Location: http://emulator/'], $headers->sent);
        self::assertSame('moved', $output);
    }

    /**
     * Each value of a header on its own line: the first one replacing the line of that name
     * sent before (e.g. PHP's own Content-Type), the others added to it
     */
    public function testSendsEachValueOfAHeaderOnItsOwnLine(): void
    {
        $headers = new MemoryHeaders();

        self::emitted(
            new ResponseEmitter($headers),
            new Response(200, [
                'Content-Type' => 'application/json',
                'Set-Cookie' => ['a=1', 'b=2'],
            ]),
        );

        self::assertSame(
            [
                'status 200',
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
    public function testSendsAHeaderWithANumericName(): void
    {
        $headers = new MemoryHeaders();

        self::emitted(new ResponseEmitter($headers), new Response(200, ['1' => 'one']));

        self::assertSame(['status 200', 'replace 1: one'], $headers->sent);
    }

    public function testSendsALongBodyWhole(): void
    {
        $body = str_repeat('0123456789', times: 2000);
        $response = new Response(200, [], $body);
        // Already read once: sent from its start
        (string) $response->getBody();

        self::assertSame($body, self::emitted(new ResponseEmitter(new MemoryHeaders()), $response));
    }

    /**
     * The status and the headers can only be sent before any output
     */
    public function testRefusesToSendOnceOutputStarted(): void
    {
        $headers = new MemoryHeaders(outputStartedAt: '/app/public/index.php:3');

        ob_start();
        try {
            (new ResponseEmitter($headers))->emit(new Response(200, ['Location' => 'x'], 'body'));
            self::fail('The response was sent');
        } catch (\LogicException $e) {
            self::assertSame(
                'Cannot send the response: output already started at /app/public/index.php:3',
                $e->getMessage(),
            );
        } finally {
            $output = (string) ob_get_clean();
        }

        self::assertSame([], $headers->sent);
        self::assertSame('', $output);
    }

    /**
     * What emitter writes sending response
     */
    private static function emitted(ResponseEmitter $emitter, Response $response): string
    {
        ob_start();
        try {
            $emitter->emit($response);
        } finally {
            $output = (string) ob_get_clean();
        }

        return $output;
    }
}
