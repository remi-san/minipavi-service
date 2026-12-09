<?php

declare(strict_types=1);

namespace MiniPaviService\Tests\Http\Dispatch;

use MiniPaviService\Client\Html\HtmlPath;
use MiniPaviService\Http\Dispatch\AtHtmlPath;
use MiniPaviService\Http\Dispatch\FromMiniPaviGateway;
use MiniPaviService\Http\Dispatch\QueryParameterEquals;
use MiniPaviService\Tests\Support\Http\HttpRequests;
use Nyholm\Psr7\ServerRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(AtHtmlPath::class)]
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

    public function testAtHtmlPathMatchesItsPathNextToTheScript(): void
    {
        $matcher = new AtHtmlPath(HtmlPath::Font);

        self::assertTrue($matcher->matches(HttpRequests::at('fonts/Minitel.ttf')));
        self::assertTrue($matcher->matches(HttpRequests::at('fonts/Minitel.ttf', ['v' => '1'])));
        self::assertFalse($matcher->matches(HttpRequests::at('')));
        self::assertFalse($matcher->matches(HttpRequests::at('fonts/Other.ttf')));

        $pages = new AtHtmlPath(HtmlPath::Page);
        self::assertTrue($pages->matches(HttpRequests::at('web')));
        self::assertTrue($pages->matches(HttpRequests::at('web', ['route' => 'games'])));
        self::assertFalse($pages->matches(HttpRequests::at('fonts/Minitel.ttf')));
        // The HTML view's query before /web
        self::assertFalse($pages->matches(HttpRequests::to('Mozilla/5.0', ['web' => 'true'])));
    }
}
