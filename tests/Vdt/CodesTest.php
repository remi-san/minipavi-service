<?php

declare(strict_types=1);

namespace MiniPaviService\Tests\Vdt;

use MiniPavi\MiniPaviCli;
use MiniPaviService\Http\Emulator\EmulatorConfig;
use MiniPaviService\Minitel\FunctionKey;
use MiniPaviService\Minitel\Keyboard;
use MiniPaviService\Minitel\LocalEcho;
use MiniPaviService\Minitel\Position;
use MiniPaviService\Minitel\Scroll;
use MiniPaviService\Vdt\G2;
use MiniPaviService\Vdt\Playing\EscapeSequence;
use MiniPaviService\Vdt\Playing\Parser;
use MiniPaviService\Vdt\Playing\Pen;
use MiniPaviService\Vdt\Playing\Player;
use MiniPaviService\Vdt\Playing\Token\ErasingNothing;
use MiniPaviService\Vdt\Playing\Token\Glyph;
use MiniPaviService\Vdt\Screen\Attribute\AttributeReader;
use MiniPaviService\Vdt\Screen\Attribute\BackgroundColor;
use MiniPaviService\Vdt\Screen\Attribute\Blinking;
use MiniPaviService\Vdt\Screen\Attribute\CharacterSize;
use MiniPaviService\Vdt\Screen\Attribute\Inversion;
use MiniPaviService\Vdt\Screen\Attribute\Masking;
use MiniPaviService\Vdt\Screen\Attribute\TextColor;
use MiniPaviService\Vdt\Screen\Attribute\Underlining;
use MiniPaviService\Vdt\Screen\Attributes;
use MiniPaviService\Vdt\Screen\Cell;
use MiniPaviService\Vdt\Screen\CharacterAttributes;
use MiniPaviService\Vdt\Screen\CoveredCells;
use MiniPaviService\Vdt\Screen\Cursor;
use MiniPaviService\Vdt\Screen\CursorState;
use MiniPaviService\Vdt\Screen\G0Characters;
use MiniPaviService\Vdt\Screen\G2Characters;
use MiniPaviService\Vdt\Screen\PageMode;
use MiniPaviService\Vdt\Screen\Part;
use MiniPaviService\Vdt\Screen\Screen;
use MiniPaviService\Vdt\Screen\ScreenCells;
use MiniPaviService\Vdt\Screen\Zone;
use MiniPaviService\Vdt\Screen\ZoneAttributes;
use MiniPaviService\Vdt\Screen\Zones;
use MiniPaviService\Vdt\Vdt;
use MiniPaviService\Vdt\Videotex;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The framework's codes are the ones MiniPaviCli defines as global constants
 */
#[CoversClass(G2::class)]
#[CoversClass(Parser::class)]
#[CoversClass(EscapeSequence::class)]
#[CoversClass(Pen::class)]
#[CoversClass(Player::class)]
#[CoversClass(ErasingNothing::class)]
#[CoversClass(Glyph::class)]
#[CoversClass(AttributeReader::class)]
#[CoversClass(BackgroundColor::class)]
#[CoversClass(Blinking::class)]
#[CoversClass(CharacterSize::class)]
#[CoversClass(Inversion::class)]
#[CoversClass(Masking::class)]
#[CoversClass(TextColor::class)]
#[CoversClass(Underlining::class)]
#[CoversClass(Attributes::class)]
#[CoversClass(CharacterAttributes::class)]
#[CoversClass(Cell::class)]
#[CoversClass(Cursor::class)]
#[CoversClass(PageMode::class)]
#[CoversClass(CursorState::class)]
#[CoversClass(G0Characters::class)]
#[CoversClass(G2Characters::class)]
#[CoversClass(Part::class)]
#[CoversClass(Screen::class)]
#[CoversClass(ScreenCells::class)]
#[CoversClass(Zone::class)]
#[CoversClass(ZoneAttributes::class)]
#[CoversClass(Zones::class)]
#[CoversClass(CoveredCells::class)]
#[CoversClass(Videotex::class)]
final class CodesTest extends TestCase
{
    public static function setUpBeforeClass(): void
    {
        // Its constants are defined in its class file
        self::assertTrue(class_exists(MiniPaviCli::class));
    }

    public function testVideotexCodes(): void
    {
        self::assertSame([
            VDT_CLRLN,
            VDT_CURON,
            VDT_CUROFF,
            VDT_FDINV,
            VDT_FDNORM,
            VDT_STARTUNDERLINE,
            VDT_STOPUNDERLINE,
            VDT_SZNORM,
            VDT_SZDBLH,
            VDT_SZDBLW,
            VDT_SZDBLHW,
            VDT_RESET_DRCS,
        ], [
            Videotex::CLEAR_LINE,
            Videotex::CURSOR_ON,
            Videotex::CURSOR_OFF,
            Inversion::Inverse->code(),
            Inversion::NoInverse->code(),
            Underlining::Underline->code(),
            Underlining::NoUnderline->code(),
            CharacterSize::Normal->code(),
            CharacterSize::DoubleHeight->code(),
            CharacterSize::DoubleWidth->code(),
            CharacterSize::Double->code(),
            Videotex::RESET_CHARSETS,
        ]);
    }

    public function testControlCodes(): void
    {
        self::assertSame([
            VDT_LEFT,
            VDT_RIGHT,
            VDT_DOWN,
            VDT_UP,
            VDT_CR,
            VDT_CLR,
            VDT_POS,
            VDT_REP,
            VDT_G0,
            VDT_G1,
            VDT_BLINK,
            VDT_FIXED,
            VDT_G2,
        ], [
            Videotex::CURSOR_LEFT,
            Videotex::CURSOR_RIGHT,
            Videotex::CURSOR_DOWN,
            Videotex::CURSOR_UP,
            Videotex::CARRIAGE_RETURN,
            Videotex::CLEAR_SCREEN,
            Videotex::POSITION,
            Videotex::REPEAT,
            Videotex::TEXT_SET,
            Videotex::MOSAIC_SET,
            Blinking::Blink->code(),
            Blinking::Fixed->code(),
            Videotex::G2,
        ]);
    }

    /**
     * The Minitel starts with every attribute off, and the codes turning them off are
     * attributes
     */
    public function testAttributesStartOffAndTheirOffCodesAreAttributes(): void
    {
        $defaults = Attributes::defaults();

        self::assertFalse($defaults->isDoubleHeight() || $defaults->isDoubleWidth());
        self::assertFalse($defaults->isBlinking());
        self::assertFalse($defaults->isMasked());
        self::assertFalse($defaults->isUnderlined());
        self::assertFalse($defaults->isInverse());
        foreach ([
            CharacterSize::Normal->code(),
            Blinking::Fixed->code(),
            Masking::Unmask->code(),
            Underlining::NoUnderline->code(),
            Inversion::NoInverse->code(),
        ] as $off) {
            self::assertSame(Videotex::ESC, $off[0]);
            self::assertNotNull(AttributeReader::read($off[1]), bin2hex($off));
        }
        // Each turns its "on" code off again
        self::assertEquals($defaults, $defaults->with(Inversion::Inverse)->with(Inversion::NoInverse));
        self::assertEquals($defaults, $defaults->with(CharacterSize::Double)->with(CharacterSize::Normal));
    }

    public function testProtocolSequences(): void
    {
        self::assertSame([PRO_MIN, PRO_MAJ, PRO_LOCALECHO_OFF, PRO_LOCALECHO_ON, PRO_ROULEAU_OFF, PRO_ROULEAU_ON], [
            Keyboard::Lowercase->sequence(),
            Keyboard::Uppercase->sequence(),
            LocalEcho::Off->sequence(),
            LocalEcho::On->sequence(),
            Scroll::Off->sequence(),
            Scroll::On->sequence(),
        ]);
    }

    public function testFunctionKeyMasks(): void
    {
        self::assertSame([
            MSK_SOMMAIRE,
            MSK_ANNULATION,
            MSK_RETOUR,
            MSK_REPETITION,
            MSK_GUIDE,
            MSK_CORRECTION,
            MSK_SUITE,
            MSK_ENVOI,
        ], [
            FunctionKey::Summary->mask(),
            FunctionKey::Cancel->mask(),
            FunctionKey::Previous->mask(),
            FunctionKey::Refresh->mask(),
            FunctionKey::Guide->mask(),
            FunctionKey::Correction->mask(),
            FunctionKey::Next->mask(),
            FunctionKey::Send->mask(),
        ]);
    }

    public function testPublicGateway(): void
    {
        self::assertSame(DEFAULT_MINIPAVI_GW, EmulatorConfig::PUBLIC_GATEWAY);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function texts(): iterable
    {
        // Except the deviations (below)
        yield 'every character it encodes' => [
            'éèàçêÉÈÀÊœŒûùôïîëâ£°±↑→↓¼½¾ÂÎ’ ňćřýšą',
        ];
        yield 'control characters' => ["a\x00b\x0Ac\x1Fd\x7Fe"];
        yield 'plain text' => ['Hello, world! 0123456789 {}~'];
    }

    /**
     * Vdt encodes as MiniPaviCli's helpers do, byte for byte
     */
    #[DataProvider('texts')]
    public function testVdtEncodesTextAsMiniPaviCli(string $text): void
    {
        self::assertSame(MiniPaviCli::toG2($text), Vdt::text($text)->toString());
        self::assertSame(MiniPaviCli::writeLine0($text), Vdt::line0($text)->toString());
    }

    /**
     * The text, what the Minitel shows with MiniPaviCli, and what it shows with Vdt
     *
     * @return iterable<string, array{string, string, string}>
     */
    public static function deviations(): iterable
    {
        // MiniPaviCli sends the cedilla with a lowercase c
        yield 'Ç' => ['Ç', 'ç', 'Ç'];
        // MiniPaviCli replaces the bytes it takes as undefined before encoding the characters
        // holding them: ← (e2 86 90) is sent as e2 86 20, shown as ? then a space
        yield '←' => ['←', '? ', '←'];
        yield 'ō' => ['ō', '? ', 'o'];
        yield 'ā' => ['ā', '? ', 'a'];
        // MiniPaviCli sends G2 codes the Minitel doesn't have, shown as _: the letter
        // without its accent, ß as ss, β as b
        yield 'ü' => ['ü', '_', 'u'];
        yield 'ä' => ['ä', '_', 'a'];
        yield 'ö' => ['ö', '_', 'o'];
        yield 'ú' => ['ú', '_', 'u'];
        yield 'ó' => ['ó', '_', 'o'];
        yield 'í' => ['í', '_', 'i'];
        yield 'á' => ['á', '_', 'a'];
        yield 'ò' => ['ò', '_', 'o'];
        yield 'ì' => ['ì', '_', 'i'];
        yield 'ß' => ['ß', '_', 'ss'];
        yield 'β' => ['β', '_', 'b'];
        // MiniPaviCli doesn't encode characters the Minitel has, sent as ?
        yield '÷' => ['÷', '?', '÷'];
        yield 'Ë' => ['Ë', '?', 'Ë'];
        // MiniPaviCli doesn't encode the Latin-1 letters the Minitel doesn't have, sent as ?, or
        // as ? and a space for those holding a byte it takes as undefined: the letter
        // without its accent, in the same case, Æ æ as AE ae, Ð ð as D d, Þ þ as TH th
        foreach (['Á' => 'A', 'Í' => 'I', 'Ï' => 'I', 'Ð' => 'D', 'Ý' => 'Y'] as $letter => $shown) {
            yield $letter => [$letter, '? ', $shown];
        }
        foreach ([
            'Ã' => 'A',
            'Ä' => 'A',
            'Å' => 'A',
            'Æ' => 'AE',
            'Ì' => 'I',
            'Ñ' => 'N',
            'Ò' => 'O',
            'Ó' => 'O',
            'Ô' => 'O',
            'Õ' => 'O',
            'Ö' => 'O',
            'Ø' => 'O',
            'Ù' => 'U',
            'Ú' => 'U',
            'Û' => 'U',
            'Ü' => 'U',
            'Þ' => 'TH',
            'ã' => 'a',
            'å' => 'a',
            'æ' => 'ae',
            'ð' => 'd',
            'ñ' => 'n',
            'õ' => 'o',
            'ø' => 'o',
            'þ' => 'th',
            'ÿ' => 'y',
        ] as $letter => $shown) {
            yield $letter => [$letter, '?', $shown];
        }
        // The Minitel has no §, nor anything like it: Vdt sends the ? the Minitel shows.
        // Sent in 7 bits, MiniPaviCli's § is ? too: VdtTest checks the screen shows ? for it
        yield '§' => ['§', '?', '?'];
    }

    /**
     * Characters the Minitel doesn't have, which MiniPaviCli sends as they are: the text, what
     * the Minitel shows with MiniPaviCli, and what it shows with Vdt
     *
     * @return iterable<string, array{string, string, string}>
     */
    public static function charactersTheMinitelDoesntHave(): iterable
    {
        // MiniPaviCli replaces the bytes it takes as undefined (0x8D, 0x81, 0x9D, 0x8F, 0x90)
        // in the characters it doesn't encode too, splitting them: the Minitel shows ? then
        // a space. Vdt sends the one ? the Minitel shows for a character it doesn't have
        yield 'č' => ['č', '? ', '?'];
        yield 'Ł' => ['Ł', '? ', '?'];
        yield 'ŝ' => ['ŝ', '? ', '?'];
        yield 'ď' => ['ď', '? ', '?'];
        yield 'Đ' => ['Đ', '? ', '?'];
        // MiniPaviCli doesn't encode the typographic characters, sent as ? (” split in two,
        // as ? and a space): Vdt sends the closest ASCII, € as EUR
        yield '«' => ['«', '?', '"'];
        yield '»' => ['»', '?', '"'];
        yield '“' => ['“', '?', '"'];
        yield '”' => ['”', '? ', '"'];
        yield '–' => ['–', '?', '-'];
        yield '—' => ['—', '?', '-'];
        yield '…' => ['…', '?', '...'];
        yield '€' => ['€', '?', 'EUR'];
    }

    /**
     * Where MiniPavi's emulator shows MiniPaviCli's text is wrong, Vdt deviates from it on
     * purpose: the Minitel shows one thing with what MiniPaviCli sends, another with what Vdt
     * sends. Both are sent as MiniPaviCli::send() sends them, in 7 bits: each character left
     * out of 7 bits is sent as ?. An x after the text shows where it ends: ? and ? then a
     * space are told apart
     */
    #[DataProvider('deviations')]
    #[DataProvider('charactersTheMinitelDoesntHave')]
    public function testVdtDeviatesFromMiniPaviCliWhereTheMinitelShowsItIsWrong(
        string $text,
        string $shownWithMiniPaviCli,
        string $shownWithVdt,
    ): void {
        self::assertStringStartsWith($shownWithMiniPaviCli . 'x', self::shown(MiniPaviCli::toG2($text . 'x')));
        self::assertStringStartsWith($shownWithVdt . 'x', self::shown(Vdt::text($text . 'x')->toString()));
    }

    /**
     * Row 1 of the screen, once bytes are sent as MiniPaviCli::send() sends them
     */
    private static function shown(string $bytes): string
    {
        $sent = mb_convert_encoding($bytes, to_encoding: '7bit');
        self::assertIsString($sent);

        return Screen::of(new Vdt($sent))->line(1);
    }

    /**
     * Vdt repeats a character as MiniPaviCli does, but for a single one, which it writes alone,
     * without MiniPaviCli's REP of 0 (VdtTest)
     */
    public function testVdtEncodesSequencesAsMiniPaviCli(): void
    {
        self::assertSame(MiniPaviCli::clearScreen(), Vdt::clearScreen()->toString());
        foreach ([2, 40, 64] as $count) {
            self::assertSame(MiniPaviCli::repeatChar('-', $count), Vdt::repeat('-', $count)->toString());
        }
    }

    /**
     * Row and column of a cell: on the status row, the first and last of the page, and one
     * between them
     *
     * @return iterable<string, array{int, int}>
     */
    public static function positions(): iterable
    {
        yield 'status row' => [0, 1];
        yield 'first cell' => [1, 1];
        yield 'last cell' => [24, 40];
        yield 'a cell between them' => [12, 7];
    }

    /**
     * Vdt and the Writer (with Videotex::position()) write POSITION and its bytes as
     * MiniPaviCli does
     */
    #[DataProvider('positions')]
    public function testPositionIsEncodedAsMiniPaviCli(int $row, int $col): void
    {
        self::assertSame(MiniPaviCli::setPos($col, $row), Vdt::position(new Position($row, $col))->toString());
        self::assertSame(MiniPaviCli::setPos($col, $row), Videotex::position($row, $col));
    }

    /**
     * The sequence Vdt and the Writer write for REPEAT, with its byte, is MiniPaviCli's
     */
    public function testVideotexEncodesRepeatAsMiniPaviCli(): void
    {
        foreach ([1, 2, 39, Videotex::MAX_REPEAT] as $count) {
            self::assertSame(MiniPaviCli::repeatChar('-', $count + 1), '-' . Videotex::repeat($count));
        }
    }

    /**
     * No REP when there is nothing more to repeat, and one more REP for each MAX_REPEAT beyond
     * the first, each count a 7-bit byte
     */
    public function testVideotexSplitsRepeatsBeyondWhatOneRepGives(): void
    {
        self::assertSame('', Videotex::repeat(0));
        self::assertSame("\x12\x7F\x12\x41", Videotex::repeat(Videotex::MAX_REPEAT + 1));
        self::assertSame("\x12\x7F\x12\x7F", Videotex::repeat(2 * Videotex::MAX_REPEAT));
    }
}
