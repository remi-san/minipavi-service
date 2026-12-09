<?php

declare(strict_types=1);

namespace MiniPaviService\Tests\Client\Html;

use MiniPaviService\Client\Html\HtmlFont;
use MiniPaviService\InvalidValueException;
use MiniPaviService\Tests\Support\Http\HttpRequests;
use MiniPaviService\Tests\Support\Page\MemoryFiles;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The HTML client's font: what a browser asking for it gets
 */
#[CoversClass(HtmlFont::class)]
final class HtmlFontTest extends TestCase
{
    public function testIsServedForBrowsersToKeep(): void
    {
        $response = (new HtmlFont('/fonts/font.ttf', new MemoryFiles([
            '/fonts/font.ttf' => 'FONT',
        ])))->handle(HttpRequests::at('fonts/Minitel.ttf'));

        self::assertSame(200, $response->getStatusCode());
        self::assertSame(['font/ttf'], $response->getHeader('Content-Type'));
        self::assertSame(['public, max-age=31536000'], $response->getHeader('Cache-Control'));
        self::assertSame('FONT', (string) $response->getBody());
    }

    public function testIsTheMinitelFontByDefault(): void
    {
        self::assertSame(
            file_get_contents(HtmlFont::MINITEL_FONT),
            (string) (new HtmlFont())
                ->handle(HttpRequests::at('fonts/Minitel.ttf'))
                ->getBody(),
        );
    }

    public function testAFontThatCantBeReadIsAnError(): void
    {
        $this->expectException(InvalidValueException::class);
        $this->expectExceptionMessage('Font file not found: /missing.ttf');

        (new HtmlFont('/missing.ttf'))->handle(HttpRequests::at('fonts/Minitel.ttf'));
    }
}
