<?php

declare(strict_types=1);

namespace MiniPaviService\Tests\Minitel;

use MiniPaviService\Minitel\FunctionKey;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(FunctionKey::class)]
final class FunctionKeyTest extends TestCase
{
    public function testHasTheNamesTheGatewaySends(): void
    {
        // The fctn values of MiniPavi's lib/class.MiniPavi.php for the function keys
        self::assertEqualsCanonicalizing(
            ['ENVOI', 'RETOUR', 'REPETITION', 'GUIDE', 'ANNULATION', 'SOMMAIRE', 'CORRECTION', 'SUITE'],
            array_column(FunctionKey::cases(), 'value'),
        );
        self::assertSame(FunctionKey::Send, FunctionKey::tryFrom('ENVOI'));
    }

    public function testEachKeyHasItsBitInValidWith(): void
    {
        // MSK_* of MiniPaviCli, in its order: SOMMAIRE, ANNULATION, RETOUR, REPETITION, GUIDE,
        // CORRECTION, SUITE, ENVOI
        self::assertSame([1, 2, 4, 8, 16, 32, 64, 128], array_map(static fn(FunctionKey $key) => $key->mask(), [
            FunctionKey::Summary,
            FunctionKey::Cancel,
            FunctionKey::Previous,
            FunctionKey::Refresh,
            FunctionKey::Guide,
            FunctionKey::Correction,
            FunctionKey::Next,
            FunctionKey::Send,
        ]));
    }

    public function testMasksCombineTheKeys(): void
    {
        // Each key's mask against MiniPaviCli's: see Vdt\CodesTest
        self::assertSame(128 | 64, FunctionKey::masks(FunctionKey::Send, FunctionKey::Next));
        self::assertSame(0, FunctionKey::masks());
    }

    public function testXmlNameIsTheLowercaseName(): void
    {
        foreach (FunctionKey::cases() as $key) {
            self::assertSame(strtolower($key->value), $key->xmlName());
            self::assertSame($key, FunctionKey::fromXmlName($key->xmlName()));
        }
        self::assertNull(FunctionKey::fromXmlName('enter'));
        self::assertNull(FunctionKey::fromXmlName('ENVOI'));
    }
}
