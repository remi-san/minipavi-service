<?php

declare(strict_types=1);

namespace MiniPaviService\Client\Html;

use MiniPaviService\InvalidValueException;
use MiniPaviService\Io\FileReader;
use MiniPaviService\Io\Files;
use Nyholm\Psr7\Response;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * The TrueType font of HtmlClient's screen, served at its own URL (url()), next to the
 * service's script, rather than in each page: a browser keeps it from one page (one key
 * press) to the next.
 */
final readonly class HtmlFont implements RequestHandlerInterface
{
    // Minitel-Canvas's Minitel font (resources/fonts, CC0)
    public const MINITEL_FONT = __DIR__ . '/../../../resources/fonts/Minitel.ttf';

    // Where it is served, in the folder of the service's script: whatever the font's file
    private const PATH = 'fonts/Minitel.ttf';

    // How long a browser keeps it, in seconds: a year
    private const MAX_AGE = 31_536_000;

    /**
     * @param string $file the font (e.g. MINITEL_FONT): its glyphs 1 em wide, 1.25 em high
     * @param FileReader $files reads the font's file
     */
    public function __construct(
        private string $file = self::MINITEL_FONT,
        private FileReader $files = new Files(),
    ) {}

    /**
     * URL of the font of the service at serviceUrl: fonts/Minitel.ttf in the folder of its
     * script (http://example.org/Svc/index.php: http://example.org/Svc/fonts/Minitel.ttf)
     *
     * @param string $serviceUrl URL of the service's script, without query
     */
    public static function url(string $serviceUrl): string
    {
        // The script's name, the last part of its path, replaced
        $parts = explode('/', $serviceUrl);
        $parts[array_key_last($parts)] = self::PATH;

        return implode('/', $parts);
    }

    /**
     * Whether url, a URL asked for (its query, if any, aside), is the font's (url())
     *
     * @param string $serviceUrl URL of the service's script, without query
     */
    public static function isAt(string $url, string $serviceUrl): bool
    {
        return explode('?', $url)[0] === self::url($serviceUrl);
    }

    /**
     * The font, for browsers to keep (Cache-Control), whatever the request
     *
     * @throws InvalidValueException if the font's file can't be read
     */
    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        $font = $this->files->read($this->file) ?? throw new InvalidValueException(
            "Font file not found: {$this->file}",
        );

        return new Response(
            200,
            ['Content-Type' => 'font/ttf', 'Cache-Control' => 'public, max-age=' . self::MAX_AGE],
            $font,
        );
    }
}
