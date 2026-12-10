<?php

declare(strict_types=1);

namespace MiniPaviService\Page\Display;

use MiniPaviService\InvalidValueException;
use MiniPaviService\Minitel\Color;
use MiniPaviService\Minitel\Position;
use MiniPaviService\Minitel\ScreenSize;
use MiniPaviService\Minitel\Terminal;
use MiniPaviService\Vdt\Screen\Attribute\TextColor;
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
     * @param ?int $row of the key, centered on it; null for the last row (the one above it for
     *                  an adapter)
     *
     * @throws InvalidValueException for a row off the screen, or for labels going past the
     *                               last column together, as for an adapter (Shift's, then
     *                               the key's): the terminal is known only when it is
     *                               displayed
     */
    public function __construct(
        private string $label,
        private string $shiftLabel,
        private ?int $row,
        private Color $color,
    ) {
        // Too wide to be centered, Shift's label starts in column 1, the badge right after it;
        // its Position checks the row is on the screen
        $max = Key::maxLabelLength(new Position($this->adapterRow()));
        $length = Vdt::textLength($shiftLabel) + Vdt::textLength($label);
        if ($length > $max) {
            throw new InvalidValueException(
                "End key '{$label}' doesn't fit on its row after '{$shiftLabel}': the two labels are {$max} "
                . "characters at most, {$length} given",
            );
        }
    }

    public function toVdt(Terminal $terminal): Vdt
    {
        if ($terminal->isAdapter()) {
            $start = $this->adapterStart();

            return Vdt::join(
                Vdt::position($start),
                Vdt::attributes(new TextColor(Color::White)),
                Vdt::text($this->shiftLabel),
                Key::badge($this->label, $this->color, $this->badgeAfterShift($start)),
            );
        }

        $start = Position::centered($this->row ?? ScreenSize::ROWS, $this->badgeWidth());

        return Vdt::position($start)->append(Key::badge($this->label, $this->color, $start));
    }

    /**
     * Where an adapter's label of Shift starts, centered with the badge after it
     */
    private function adapterStart(): Position
    {
        return Position::centered($this->adapterRow(), Vdt::textLength($this->shiftLabel) + $this->badgeWidth());
    }

    /**
     * Row of the key for an adapter: its own, or the one above the last
     */
    private function adapterRow(): int
    {
        return $this->row ?? (ScreenSize::ROWS - 1);
    }

    /**
     * Where the badge starts after the label of Shift, from start
     *
     * @throws InvalidValueException past the last column
     */
    private function badgeAfterShift(Position $start): Position
    {
        return new Position($start->row, $start->col + Vdt::textLength($this->shiftLabel));
    }

    /**
     * Cells of the badge: the label with two on each side
     */
    private function badgeWidth(): int
    {
        return Vdt::textLength($this->label) + 4;
    }
}
