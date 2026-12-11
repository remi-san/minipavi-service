<?php

declare(strict_types=1);

namespace MiniPaviService\Vdt;

use MiniPaviService\InvalidValueException;
use MiniPaviService\Vdt\Playing\CellCounter;
use MiniPaviService\Vdt\Playing\Player;

/**
 * The most cells Videotex content may draw, for content that may be anything (the screen a
 * browser posts back, HtmlForm::read()): what playing it costs follows the cells it draws,
 * not its bytes, as a REP draws up to 63 characters and a CAN up to 40 spaces in 2 bytes.
 * Checking it plays the content up to the limit only. Immutable.
 */
final readonly class DrawingLimit
{
    /**
     * @param int $maxCells the most cells content may draw: characters, delimiters,
     *                      repetitions of REP and spaces of CAN, each counted once
     */
    public function __construct(
        private int $maxCells,
    ) {}

    /**
     * The content, if it draws no more than maxCells
     *
     * @throws InvalidValueException if it draws more
     */
    public function check(Vdt $vdt): Vdt
    {
        (new Player())->play($vdt, new CellCounter($this->maxCells));

        return $vdt;
    }
}
