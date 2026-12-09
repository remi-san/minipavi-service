<?php

declare(strict_types=1);

namespace MiniPaviService\Client\Html;

use MiniPaviService\InvalidValueException;
use MiniPaviService\Minitel\InputDisplay;
use MiniPaviService\Minitel\Mask;
use MiniPaviService\Minitel\Span;
use MiniPaviService\Vdt\Vdt;

/**
 * An input of HtmlClient's page, over the cells of the screen where the user types (a line of
 * an input field, or a field of a form), the text it is prefilled with, its mask (a
 * password's), and the character the gateway draws in its empty cells
 */
final readonly class HtmlField
{
    /**
     * @param ?Mask $mask shown for each character typed; null: what is typed
     * @param string $spaceChar drawn in its empty cells: its first character, one at least
     *                          (HtmlInput gives the one the gateway draws: InputDisplay's,
     *                          or the gateway's own when it has none)
     *
     * @throws InvalidValueException for an empty spaceChar: drawn() would repeat whatever
     *                               character the Minitel showed last
     */
    public function __construct(
        public Span $span,
        public string $text = '',
        public ?Mask $mask = null,
        public string $spaceChar = InputDisplay::SPACE_CHAR,
    ) {
        if ($spaceChar === '') {
            throw new InvalidValueException('A field shows one character at least in its empty cells, not none');
        }
    }

    /**
     * Whether it is masked (a password's)
     */
    public function isMasked(): bool
    {
        return $this->mask !== null;
    }

    /**
     * The field as the Minitel shows it once the text is typed in, as the gateway draws it
     * (MiniPavi 1.6.1, MiniPavi::addCommandInput*()) and echoes what is typed: the first
     * character of spaceChar in each of its cells, then, from its start, the text, cut to its
     * length, or its mask for each character
     */
    public function drawn(string $typed): Vdt
    {
        $start = Vdt::position($this->span->start);
        $text = $this->span->cut($typed);

        return Vdt::join(
            $start,
            Vdt::repeat(mb_substr($this->spaceChar, start: 0, length: 1), $this->span->length),
            $start,
            Vdt::text($this->mask?->shown($text) ?? $text),
        );
    }
}
