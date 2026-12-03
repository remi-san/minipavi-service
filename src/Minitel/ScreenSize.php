<?php

declare(strict_types=1);

namespace MiniPaviService\Minitel;

/**
 * Size of the Minitel screen, for the whole framework: rows 1 to ROWS below the status line
 * (row 0), of COLS columns
 */
final readonly class ScreenSize
{
    public const ROWS = 24;
    public const COLS = 40;

    private function __construct() {}

    /**
     * Whether row is a row of the screen: 0 (the status line) to ROWS
     */
    public static function hasRow(int $row): bool
    {
        return $row >= 0 && $row <= self::ROWS;
    }

    /**
     * Whether col is a column of the screen: 1 to COLS
     */
    public static function hasColumn(int $col): bool
    {
        return $col >= 1 && $col <= self::COLS;
    }
}
