<?php

declare(strict_types=1);

namespace MiniPaviService\Tests\Client\Html;

use MiniPaviService\Client\Html\HtmlFont;
use MiniPaviService\InvalidValueException;
use MiniPaviService\Tests\Support\HttpRequests;
use MiniPaviService\Tests\Support\MemoryFiles;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The HTML client's font: where it is, next to the service's script, and what a browser asking
 * for it gets
 */
#[CoversClass(HtmlFont::class)]
final class HtmlFontTest extends TestCase
{
    /**
     * @return iterable<string, array{string, string}>
     */
    public static function services(): iterable
    {
        yield 'a service in a folder' => [
            'http://example.org/Svc/index.php',
            'http://example.org/Svc/fonts/Minitel.ttf',
        ];
        yield 'a service at the root' => [
            'https://example.org:8443/index.php',
            'https://example.org:8443/fonts/Minitel.ttf',
        ];
        yield 'a script by another name' => [
            'http://services/a/b/service.php',
            'http://services/a/b/fonts/Minitel.ttf',
        ];
    }

    #[DataProvider('services')]
    public function testIsInTheFolderOfTheServicesScript(string $serviceUrl, string $fontUrl): void
    {
        self::assertSame($fontUrl, HtmlFont::url($serviceUrl));
        self::assertTrue(HtmlFont::isAt($fontUrl, $serviceUrl));
    }

    public function testIsAtItsUrlWhateverTheQuery(): void
    {
        $service = 'http://example.org/Svc/index.php';

        self::assertTrue(HtmlFont::isAt('http://example.org/Svc/fonts/Minitel.ttf?v=1?2', $service));
        self::assertTrue(HtmlFont::isAt('http://example.org/Svc/fonts/Minitel.ttf?', $service));
        self::assertFalse(HtmlFont::isAt('http://example.org/Svc/fonts/Minitel.ttfx', $service));
        self::assertFalse(HtmlFont::isAt('http://example.org/fonts/Minitel.ttf', $service));
        self::assertFalse(HtmlFont::isAt('http://example.org/Svc/index.php?web=true', $service));
    }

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
