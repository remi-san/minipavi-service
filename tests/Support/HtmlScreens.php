<?php

declare(strict_types=1);

namespace MiniPaviService\Tests\Support;

use MiniPaviService\Client\Html\HtmlRenderer;
use MiniPaviService\Minitel\ScreenSize;
use MiniPaviService\Vdt\Screen\Screen;
use MiniPaviService\Vdt\Vdt;

/**
 * The HTML of a screen, as HtmlRenderer draws it with the Minitel font, and as the
 * HtmlRenderer tests expect it
 */
final class HtmlScreens
{
    /**
     * HTML of the screen Videotex content draws
     */
    public static function render(Vdt $vdt): string
    {
        return (new HtmlRenderer(HtmlRenderer::MINITEL_FONT))->render(Screen::of($vdt));
    }

    /**
     * HTML of the screen Videotex content draws from row 1, column 1, e.g. attributes and a
     * character
     */
    public static function renderCell(string $vdt): string
    {
        return self::render(new Vdt("\x1F\x41\x41" . $vdt));
    }

    /**
     * HTML of a screen whose row 1 starts with these cells, the others empty
     */
    public static function screenWith(string ...$cells): string
    {
        return (
            '<div class="minitel">'
            . str_repeat('<span class="c status"> </span>', ScreenSize::COLS)
            . implode('', array_pad(
                $cells,
                length: ScreenSize::ROWS * ScreenSize::COLS,
                value: '<span class="c"> </span>',
            ))
            . '</div>'
        );
    }
}
