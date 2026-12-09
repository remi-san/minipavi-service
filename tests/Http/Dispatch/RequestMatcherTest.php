<?php

declare(strict_types=1);

namespace MiniPaviService\Tests\Http\Dispatch;

use MiniPaviService\Http\Dispatch\AtHtmlFontUrl;
use MiniPaviService\Http\Dispatch\FromMiniPaviGateway;
use MiniPaviService\Http\Dispatch\QueryParameterEquals;
use MiniPaviService\Tests\Support\HttpRequests;
use Nyholm\Psr7\ServerRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(AtHtmlFontUrl::class)]
#[CoversClass(FromMiniPaviGateway::class)]
#[CoversClass(QueryParameterEquals::class)]
final class RequestMatcherTest extends TestCase
{
    public function testFromMiniPaviGatewayMatchesItsUserAgent(): void
    {
        self::assertTrue((new FromMiniPaviGateway())->matches(HttpRequests::to('MiniPAVI')));
        self::assertTrue((new FromMiniPaviGateway())->matches(HttpRequests::to('Mozilla/5.0 (MiniPAVI gateway)')));
        self::assertFalse((new FromMiniPaviGateway())->matches(HttpRequests::to('Mozilla/5.0')));
        self::assertFalse((new FromMiniPaviGateway())->matches(new ServerRequest('GET', '/')));
    }

    public function testQueryParameterEqualsMatchesThatValueOnly(): void
    {
        $matcher = new QueryParameterEquals('web', 'true');

        self::assertTrue($matcher->matches(HttpRequests::to('Mozilla/5.0', ['web' => 'true'])));
        self::assertFalse($matcher->matches(HttpRequests::to('Mozilla/5.0', ['web' => 'TRUE'])));
        self::assertFalse($matcher->matches(HttpRequests::to('Mozilla/5.0', ['web' => '1'])));
        self::assertFalse($matcher->matches(HttpRequests::to('Mozilla/5.0')));
        // Not text (web[]=true)
        self::assertFalse($matcher->matches((new ServerRequest('GET', '/'))->withQueryParams(['web' => ['true']])));
    }

    public function testAtHtmlFontUrlMatchesTheFontNextToTheScript(): void
    {
        $matcher = new AtHtmlFontUrl();

        self::assertTrue($matcher->matches(HttpRequests::at('fonts/Minitel.ttf')));
        self::assertTrue($matcher->matches(HttpRequests::at('fonts/Minitel.ttf', ['v' => '1'])));
        self::assertFalse($matcher->matches(HttpRequests::at('')));
        self::assertFalse($matcher->matches(HttpRequests::at('fonts/Other.ttf')));
    }

    public function testAtHtmlFontUrlMatchesTheFontAsAPathAfterTheScript(): void
    {
        $matcher = new AtHtmlFontUrl();

        // As php -S gives it: the path after the script, in PHP_SELF and as PATH_INFO
        self::assertTrue($matcher->matches(HttpRequests::at(
            'fonts/Minitel.ttf',
            serviceUrl: 'http://services/Svc/index.php/fonts/Minitel.ttf',
            server: ['PATH_INFO' => '/fonts/Minitel.ttf'],
        )));
        // The font's path after the script, not the folder's
        self::assertFalse($matcher->matches(HttpRequests::at(
            'index.php/fonts/Minitel.ttf',
            serviceUrl: 'http://services/Svc/index.php/fonts/Minitel.ttf',
            server: ['PATH_INFO' => '/fonts/Minitel.ttf'],
        )));
        // A PATH_INFO the script's URL doesn't end with, empty, or not text, is not cut
        self::assertTrue($matcher->matches(HttpRequests::at('fonts/Minitel.ttf', server: ['PATH_INFO' => '/other'])));
        self::assertTrue($matcher->matches(HttpRequests::at('fonts/Minitel.ttf', server: ['PATH_INFO' => ''])));
        self::assertFalse($matcher->matches(HttpRequests::at(
            'fonts/Minitel.ttf',
            serviceUrl: 'http://services/Svc/index.php/fonts/Minitel.ttf',
            server: ['PATH_INFO' => ['/fonts/Minitel.ttf']],
        )));
    }
}
