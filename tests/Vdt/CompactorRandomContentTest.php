<?php

declare(strict_types=1);

namespace MiniPaviService\Tests\Vdt;

use MiniPaviService\Minitel\Scroll;
use MiniPaviService\Tests\Support\Vdt\ScreenRows;
use MiniPaviService\Vdt\Compactor;
use MiniPaviService\Vdt\Vdt;
use MiniPaviService\Vdt\Writing\ClearedScreen;
use MiniPaviService\Vdt\Writing\DrawnCharacter;
use MiniPaviService\Vdt\Writing\DrawnSoFar;
use MiniPaviService\Vdt\Writing\KeptModes;
use MiniPaviService\Vdt\Writing\RestorablePoint;
use MiniPaviService\Vdt\Writing\ScrollRange;
use MiniPaviService\Vdt\Writing\Scrolls;
use MiniPaviService\Vdt\Writing\ShownCells;
use MiniPaviService\Vdt\Writing\ShownCharacters;
use MiniPaviService\Vdt\Writing\SplitCells;
use MiniPaviService\Vdt\Writing\StillShownWriter;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Random\Engine\Mt19937;
use Random\Randomizer;

/**
 * The compact rewrite of random content never changes the screen. Apart from CompactorTest,
 * and covering only the rewrite's own classes (not Writing\Writer, which Offset shares, nor
 * the screen model, which draws both sides of each comparison), so that its time doesn't
 * count in the mutation testing of the classes it doesn't test (#351)
 */
#[CoversClass(Compactor::class)]
#[CoversClass(StillShownWriter::class)]
#[CoversClass(DrawnCharacter::class)]
#[CoversClass(DrawnSoFar::class)]
#[CoversClass(Scrolls::class)]
#[CoversClass(ScrollRange::class)]
#[CoversClass(ShownCells::class)]
#[CoversClass(SplitCells::class)]
#[CoversClass(ShownCharacters::class)]
#[CoversClass(ClearedScreen::class)]
#[CoversClass(RestorablePoint::class)]
#[CoversClass(KeptModes::class)]
final class CompactorRandomContentTest extends TestCase
{
    /**
     * Random content, of the codes that draw or move, sometimes cut at its end, and responses
     * drawn over it, one per key: the same each run (seeded), so that a failure can be replayed
     *
     * @return iterable<string, array{Vdt, list<Vdt>}>
     */
    public static function randomContents(): iterable
    {
        $random = new Randomizer(new Mt19937(seed: 338));
        $codes = [
            'A',
            'b',
            ' ',
            ' ',
            '0',
            '~',
            "\x60",
            "\x7F",
            "\x1A",
            "\x19\x42e",
            "\x19\x23",
            "\x0C",
            "\x12\x42",
            "\x12\x45",
            "\x18",
            "\x0E",
            "\x0F",
            "\x08",
            "\x09",
            "\x0A",
            "\x0B",
            "\x0D",
            "\x1E",
            "\x1F\x40\x41",
            "\x1F\x40\x46",
            "\x1F\x41\x41",
            "\x1F\x41\x68",
            "\x1F\x43\x45",
            "\x1F\x58\x41",
            "\x1F\x58\x66",
            "\x1F\x40\x68",
            "\x1BA",
            "\x1BB",
            "\x1BG",
            "\x1BH",
            "\x1BI",
            "\x1BL",
            "\x1BM",
            "\x1BN",
            "\x1BO",
            "\x1BQ",
            "\x1BT",
            "\x1BX",
            "\x1B_",
            "\x1BZ",
            "\x1BY",
            "\x1B]",
            "\x1B\\",
            "\x11",
            "\x14",
            Scroll::On->sequence(),
            Scroll::On->sequence(),
            Scroll::Off->sequence(),
        ];
        $cuts = ['', '', '', "\x19", "\x1B", "\x1F\x43", "\x12", "\x1B\x3A"];
        $content = static fn(int $length) => implode('', array_map(
            static fn(int $code) => $codes[$code],
            array_map(static fn() => $random->getInt(0, \count($codes) - 1), range(1, $length)),
        ));
        $cut = static fn() => $cuts[$random->getInt(0, \count($cuts) - 1)];
        for ($n = 0; $n < 100; $n++) {
            yield "content {$n}" => [
                new Vdt($content($random->getInt(1, 40)) . $cut()),
                array_map(static fn() => new Vdt($content($random->getInt(1, 10)) . $cut()), range(start: 1, end: 3)),
            ];
        }
    }

    /**
     * @param list<Vdt> $responses
     */
    #[DataProvider('randomContents')]
    public function testNeverChangesTheScreen(Vdt $vdt, array $responses): void
    {
        $compact = (new Compactor())->compact($vdt);
        self::assertSame(ScreenRows::cellsDrawn($vdt), ScreenRows::cellsDrawn($compact));
        // As the web view keeps its screen: each response drawn over it, written again
        foreach ($responses as $response) {
            $vdt = $vdt->append($response);
            $compact = (new Compactor())->compact($compact->append($response));

            self::assertSame(ScreenRows::cellsDrawn($vdt), ScreenRows::cellsDrawn($compact));
        }
    }

    /**
     * @param list<Vdt> $responses
     */
    #[DataProvider('randomContents')]
    public function testWritesItsOwnRewriteAsItIs(Vdt $vdt, array $responses): void
    {
        // As the web view posts its screen back at each key: the same, again and again
        $compact = (new Compactor())->compact($vdt);
        self::assertSame(
            $compact->toString(),
            (new Compactor())
                ->compact($compact)
                ->toString(),
        );
        foreach ($responses as $response) {
            $compact = (new Compactor())->compact($compact->append($response));

            self::assertSame(
                $compact->toString(),
                (new Compactor())
                    ->compact($compact)
                    ->toString(),
            );
        }
    }
}
