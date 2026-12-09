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
 * The TrueType font of HtmlClient's screen, served at its own URL (HtmlPath::Font), next to
 * the service's script, rather than in each page: a browser keeps it from one page (one key
 * press) to the next.
 */
final readonly class HtmlFont implements RequestHandlerInterface
{
    // Minitel-Canvas's Minitel font (resources/fonts, CC0)
    public const MINITEL_FONT = __DIR__ . '/../../../resources/fonts/Minitel.ttf';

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
