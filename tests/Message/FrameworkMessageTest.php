<?php

declare(strict_types=1);

namespace MiniPaviService\Tests\Message;

use MiniPaviService\Message\FrameworkMessage;
use MiniPaviService\Message\MessagesXmlParser;
use MiniPaviService\Minitel\FunctionKey;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(FrameworkMessage::class)]
final class FrameworkMessageTest extends TestCase
{
    /**
     * @return iterable<string, array{FunctionKey, string}>
     */
    public static function keyLabels(): iterable
    {
        // As the Minitel's keyboard names them
        yield 'Sommaire' => [FunctionKey::Summary, 'Sommaire'];
        yield 'Annulation' => [FunctionKey::Cancel, 'Annulation'];
        yield 'Retour' => [FunctionKey::Previous, 'Retour'];
        yield 'Répétition' => [FunctionKey::Refresh, 'Répétition'];
        yield 'Guide' => [FunctionKey::Guide, 'Guide'];
        yield 'Correction' => [FunctionKey::Correction, 'Correction'];
        yield 'Suite' => [FunctionKey::Next, 'Suite'];
        yield 'Envoi' => [FunctionKey::Send, 'Envoi'];
    }

    #[DataProvider('keyLabels')]
    public function testEachFunctionKeyHasItsLabel(FunctionKey $key, string $label): void
    {
        self::assertSame($label, (new MessagesXmlParser())->defaults()->get(FrameworkMessage::keyLabel($key)));
    }
}
