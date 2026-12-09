<?php

declare(strict_types=1);

namespace MiniPaviService\Tests\Vdt\Writing;

use MiniPaviService\Vdt\Videotex;
use MiniPaviService\Vdt\Writing\RepeatingOutput;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(RepeatingOutput::class)]
#[CoversClass(Videotex::class)]
final class RepeatingOutputTest extends TestCase
{
    /**
     * A character sent again 64 times after itself is repeated with a REP of 63, then one of 1:
     * a REP's count stays a 7-bit byte (0x7F at most)
     */
    public function testSplitsTheRepetitionsOfACharacterBeyondWhatOneRepGives(): void
    {
        $output = new RepeatingOutput();
        for ($i = 0; $i < 65; $i++) {
            $output->put('-');
        }

        self::assertSame("-\x12\x7F\x12\x41", $output->toString());
    }

    /**
     * The character printed before the content, written 64 times, is repeated with a REP of 63,
     * then one of 1
     */
    public function testSplitsTheRepetitionsOfThePriorCharacterBeyondWhatOneRepGives(): void
    {
        $output = new RepeatingOutput();
        for ($i = 0; $i < 64; $i++) {
            $output->putPrior();
        }

        self::assertSame("\x12\x7F\x12\x41", $output->toString());
    }

    /**
     * A character sent once, then something else: no REP
     */
    public function testWritesNoRepWhenNothingIsRepeated(): void
    {
        $output = new RepeatingOutput();
        $output->put('-');
        $output->send('A');

        self::assertSame('-A', $output->toString());
    }
}
