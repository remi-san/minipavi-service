<?php

declare(strict_types=1);

namespace MiniPaviService\Tests\Http\Url;

use MiniPaviService\Http\Url\RequestOrigin;
use MiniPaviService\Http\Url\RequestUrl;
use MiniPaviService\Http\Url\UrlAttribute;
use MiniPaviService\Http\Url\WithUrls;
use MiniPaviService\Tests\Support\Http\RecordingHandler;
use Nyholm\Psr7\ServerRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(UrlAttribute::class)]
#[CoversClass(WithUrls::class)]
final class WithUrlsTest extends TestCase
{
    public function testGivesTheRequestWithItsUrls(): void
    {
        $handler = new RecordingHandler();
        $request = new ServerRequest('GET', '/Svc/?web=true', [], null, '1.1', [
            'HTTP_HOST' => 'example.org',
            'PHP_SELF' => '/Svc/index.php',
            'REQUEST_URI' => '/Svc/?web=true',
        ]);

        (new WithUrls($handler, new RequestUrl(new RequestOrigin())))->handle($request);

        self::assertSame('http://example.org/Svc/index.php', UrlAttribute::Service->of($handler->requests[0]));
        self::assertSame('http://example.org/Svc/?web=true', UrlAttribute::Current->of($handler->requests[0]));
    }

    public function testUrlsAreOnlyThoseOfWithUrls(): void
    {
        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('No minipavi.serviceUrl attribute: the request must go through WithUrls');

        UrlAttribute::Service->of(new ServerRequest('GET', '/'));
    }
}
