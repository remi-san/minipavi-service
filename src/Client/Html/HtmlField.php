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
     * @param string $spaceChar drawn in its empty cells (HtmlInput gives InputDisplay's)
     *
     * @throws InvalidValueException for a spaceChar that can't show in the empty cells of a
     *                               field (InputDisplay::checkSpaceChar()): the input may be
     *                               posted back by the browser
     */
    public function __construct(
        public Span $span,
        public string $text = '',
        public ?Mask $mask = null,
        public string $spaceChar = InputDisplay::SPACE_CHAR,
    ) {
        InputDisplay::checkSpaceChar($spaceChar);
    }

    /**
     * Whether it is masked (a password's)
     */
    public function isMasked(): bool
    {
        return $this->mask !== null;
    }

    /**
     * What is typed in the field, of what the browser posted for it (which may be anything),
     * held as the gateway holds what a Minitel sends (MiniPavi 1.6.1,
     * MiniPavi::receiveFromUser()): UTF-8 (anything else replaced, as mb_scrub() does),
     * without control characters, cut to its length in characters
     */
    public function typed(string $posted): string
    {
        return $this->span->cut((string) preg_replace(
            '/\p{Cc}/u',
            replacement: '',
            subject: mb_scrub($posted, encoding: 'UTF-8'),
        ));
    }

    /**
     * The field as the Minitel shows it once the text is typed in, as the gateway draws it
     * (MiniPavi 1.6.1, MiniPavi::addCommandInput*()) and echoes what is typed: spaceChar in
     * each of its cells, then, from its start, the text, cut to its length, or its mask for
     * each character
     */
    public function drawn(string $typed): Vdt
    {
        $start = Vdt::position($this->span->start);
        $text = $this->span->cut($typed);

        return Vdt::join(
            $start,
            Vdt::repeat($this->spaceChar, $this->span->length),
            $start,
            Vdt::text($this->mask?->shown($text) ?? $text),
        );
    }
}
