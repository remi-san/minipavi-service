<?php

declare(strict_types=1);

namespace MiniPaviService\Page\Display;

use MiniPaviService\InvalidValueException;
use MiniPaviService\Minitel\Color;
use MiniPaviService\Minitel\Position;
use MiniPaviService\Minitel\ScreenSize;
use MiniPaviService\Minitel\Terminal;
use MiniPaviService\Vdt\Vdt;

/**
 * Hint telling how to come back to this screen (<endkey> in the page XML format): the key
 * Connexion/fin, as a badge, centered. ESP32/Minimit adapters need Shift with the key: the
 * label of Shift comes before it, on row 23 for them, on row 24 otherwise. The labels are
 * messages (FrameworkMessage::EndKey, EndKeyShift).
 */
final readonly class EndKey implements Element
{
    /**
     * @param string $label label of the key
     * @param string $shiftLabel shown before it, for adapters
     *
     * @throws InvalidValueException for labels going past the last column after that of
     *                               Shift: the terminal is known only when it is displayed
     */
    public function __construct(
        private string $label,
        private string $shiftLabel,
        private ?Position $position,
        private Color $color,
    ) {
        try {
            Key::labelSpan($label, $this->badgeAfterShift($this->adapterStart()));
        } catch (InvalidValueException $e) {
            throw new InvalidValueException(
                "End key '{$label}' doesn't fit on its row after '{$shiftLabel}': {$e->getMessage()}",
                previous: $e,
            );
        }
    }

    public function toVdt(Terminal $terminal): Vdt
    {
        if ($terminal->isAdapter()) {
            $start = $this->adapterStart();

            return Vdt::join(
                Vdt::position($start),
                Vdt::textColor(Color::White),
                Vdt::text($this->shiftLabel),
                Key::badge($this->label, $this->color, $this->badgeAfterShift($start)),
            );
        }

        $start = Position::centered($this->position->row ?? ScreenSize::ROWS, $this->badgeWidth());

        return Vdt::position($start)->append(Key::badge($this->label, $this->color, $start));
    }

    /**
     * Where an adapter's label of Shift starts, centered with the badge after it
     */
    private function adapterStart(): Position
    {
        return Position::centered(
            $this->position->row ?? (ScreenSize::ROWS - 1),
            mb_strlen($this->shiftLabel) + $this->badgeWidth(),
        );
    }

    /**
     * Where the badge starts after the label of Shift, from start
     *
     * @throws InvalidValueException past the last column
     */
    private function badgeAfterShift(Position $start): Position
    {
        return new Position($start->row, $start->col + mb_strlen($this->shiftLabel));
    }

    /**
     * Cells of the badge: the label with two on each side
     */
    private function badgeWidth(): int
    {
        return mb_strlen($this->label) + 4;
    }
}
