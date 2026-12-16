<?php

declare(strict_types=1);

namespace MiniPaviService\Tests\Vdt;

use MiniPaviService\Minitel\Scroll;
use MiniPaviService\Vdt\Compactor;
use MiniPaviService\Vdt\Screen\Screen;
use MiniPaviService\Vdt\Vdt;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * What the compact rewrite costs, as the web view runs it on the screen a browser posts back:
 * in time, no more than the screen model (Screen) costs, and in memory, no more than the
 * screen. Apart from CompactorTest, so that its time doesn't count in the mutation testing of
 * each class the rewrite uses, as it covers only Compactor
 */
#[CoversClass(Compactor::class)]
final class CompactorCostTest extends TestCase
{
    /**
     * Scrolling a full screen costs it no more than it costs the screen model: only the
     * characters a scroll can split are looked at (Writing\SplitCells), not the whole screen
     */
    public function testScrollingCostsAboutWhatTheScreenModelDoes(): void
    {
        $roll = Scroll::On->sequence();
        // A full screen, then scrolls down (VT on row 1) and up (LF on row 24), each a whole
        // screen moved; rows of tall characters scrolled up
        $contents = [
            "\x1F\x41\x41"
                . str_repeat('A', times: 959)
                . $roll
                . str_repeat("\x1F\x41\x41\x0B\x1F\x58\x41\x0A", times: 1024),
            $roll . "\x1F\x58\x41" . str_repeat("\x1BM" . str_repeat('T', times: 38) . "\x0D\x0A\x0A", times: 200),
            // A tall row split, then the screen scrolled up and down, a screen each way, the
            // last character scrolled off: written with its scrolls (Writing\Scrolls)
            "\x1F\x42\x41\x1BM"
                . str_repeat('T', times: 40)
                . $roll
                . "\x1F\x58\x41\x0A"
                . str_repeat(str_repeat("\x0A", times: 24) . str_repeat("\x0B", times: 24), times: 200),
        ];
        foreach ($contents as $content) {
            $vdt = new Vdt(substr($content, offset: 0, length: 8 * 1024));
            $screen = self::fastest(static fn() => Screen::of($vdt));

            self::assertLessThan(4 * $screen, self::fastest(static fn() => (new Compactor())->compact($vdt)));
        }
    }

    /**
     * What it keeps of what is drawn is bounded by the screen, not by the content: 8 KB of
     * repetitions, drawing 63 characters each, cost no more memory than 8 KB of text, on
     * row 0 too
     */
    public function testKeepsNoMoreThanTheScreenOfWhatIsDrawn(): void
    {
        // The peak memory of 8 KB of the sequence repeated
        $peak = static function (string $sequence): int {
            $vdt = new Vdt(substr(str_repeat($sequence, 8 * 1024), offset: 0, length: 8 * 1024));
            // Without the garbage of the tests before, which collecting it while measuring
            // would take off the peak
            gc_collect_cycles();
            $before = memory_get_usage();
            memory_reset_peak_usage();
            (new Compactor())->compact($vdt);

            return memory_get_peak_usage() - $before;
        };
        // Once first, so that the classes it loads, depending on the tests run before, don't
        // count in the text's
        $peak('A');
        $text = $peak('A');

        self::assertLessThan(2 * $text, $peak("A\x12\x7F"));
        self::assertLessThan(2 * $text, $peak("\x1F\x40\x41A\x12\x7F"));
    }

    /**
     * The time of the fastest of 3 runs, the least disturbed by what else runs, in nanoseconds
     */
    private static function fastest(callable $run): float
    {
        $times = [];
        for ($n = 0; $n < 3; $n++) {
            $start = hrtime(true);
            $run();
            $times[] = hrtime(true) - $start;
        }

        return (float) min($times);
    }
}
