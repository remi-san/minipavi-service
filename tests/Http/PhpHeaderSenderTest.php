<?php

declare(strict_types=1);

namespace MiniPaviService\Tests\Http;

use MiniPaviService\Http\PhpHeaderSender;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;

/**
 * In separate processes: the status is PHP's, set once for the process. PHP's command line
 * keeps no header (headers_list() is empty there), but a Location sets the status to 302.
 * PHPUnit buffers the output of a separate process, so output never started there.
 */
#[CoversClass(PhpHeaderSender::class)]
final class PhpHeaderSenderTest extends TestCase
{
    #[RunInSeparateProcess]
    public function testSendsTheStatusWithPhp(): void
    {
        $headers = new PhpHeaderSender();

        self::assertNull($headers->outputStartedAt());
        $headers->status(404);

        self::assertSame(404, http_response_code());
    }

    #[RunInSeparateProcess]
    public function testSendsAHeaderReplacingWithPhp(): void
    {
        (new PhpHeaderSender())->replace('Location', 'http://emulator/');

        self::assertSame(302, http_response_code());
    }

    /**
     * Only that the header reaches PHP: that it is added rather than replacing the lines of its
     * name can't be seen from the command line, which keeps no header
     */
    #[RunInSeparateProcess]
    public function testSendsAHeaderAddedWithPhp(): void
    {
        (new PhpHeaderSender())->add('Location', 'http://emulator/');

        self::assertSame(302, http_response_code());
    }
}
