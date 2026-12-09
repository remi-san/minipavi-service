<?php

declare(strict_types=1);

namespace MiniPaviService\Tests\Client\Html;

use MiniPaviService\Client\Html\HtmlPath;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Where the HTML client is: in the folder of the service's script
 */
#[CoversClass(HtmlPath::class)]
final class HtmlPathTest extends TestCase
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
    public function testTheFontIsInTheFolderOfTheServicesScript(string $serviceUrl, string $fontUrl): void
    {
        self::assertSame($fontUrl, HtmlPath::Font->url($serviceUrl));
        self::assertTrue(HtmlPath::Font->isAt($fontUrl, $serviceUrl));
    }

    public function testIsAtItsUrlWhateverTheQuery(): void
    {
        $service = 'http://example.org/Svc/index.php';

        self::assertTrue(HtmlPath::Font->isAt('http://example.org/Svc/fonts/Minitel.ttf?v=1?2', $service));
        self::assertTrue(HtmlPath::Font->isAt('http://example.org/Svc/fonts/Minitel.ttf?', $service));
        self::assertFalse(HtmlPath::Font->isAt('http://example.org/Svc/fonts/Minitel.ttfx', $service));
        self::assertFalse(HtmlPath::Font->isAt('http://example.org/fonts/Minitel.ttf', $service));
        self::assertFalse(HtmlPath::Font->isAt('http://example.org/Svc/index.php?web=true', $service));
    }

    public function testThePagesAreWebInTheFolderOfTheServicesScript(): void
    {
        self::assertSame('http://example.org/Svc/web', HtmlPath::Page->url('http://example.org/Svc/index.php'));
        self::assertSame('http://example.org/web', HtmlPath::Page->url('http://example.org/index.php'));
        self::assertTrue(HtmlPath::Page->isAt(
            'http://example.org/Svc/web?route=games',
            'http://example.org/Svc/index.php',
        ));
        self::assertFalse(HtmlPath::Page->isAt('http://example.org/Svc/?web=true', 'http://example.org/Svc/index.php'));
    }
}
