<?php

declare(strict_types=1);

namespace MiniPaviService\Tests\Gateway\Command;

use MiniPaviService\Gateway\Command\CallMode;
use MiniPaviService\Gateway\Command\Command;
use MiniPaviService\Gateway\Command\FormCommand;
use MiniPaviService\Gateway\Command\InputCommand;
use MiniPaviService\Gateway\Command\ServiceCallCommand;
use MiniPaviService\Gateway\Command\WaitForKeyCommand;
use MiniPaviService\Minitel\FormField;
use MiniPaviService\Minitel\InputField;
use MiniPaviService\Minitel\InputForm;
use MiniPaviService\Minitel\Position;
use MiniPaviService\Minitel\Span;
use MiniPaviService\Tests\Support\Http\DescribedCommand;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Each command reaches a client's sender as what the gateway does with it (Command::sendWith()):
 * what each client then sends is MiniPaviClientTest's and the HtmlClient tests'
 */
#[CoversClass(FormCommand::class)]
#[CoversClass(InputCommand::class)]
#[CoversClass(ServiceCallCommand::class)]
#[CoversClass(WaitForKeyCommand::class)]
final class SentCommandsTest extends TestCase
{
    /**
     * Each command, built by the test that sends it, and what it asks
     *
     * @return iterable<string, array{\Closure(): Command, string}>
     */
    public static function commands(): iterable
    {
        yield 'waiting for a key' => [static fn() => new WaitForKeyCommand(), 'wait for a key'];
        yield 'reading an input' => [
            static fn() => new InputCommand(new InputField(new Span(new Position(5, 1), 40), lines: 2)),
            'read an input of 2 line(s)',
        ];
        yield 'reading a form' => [
            static fn() => new FormCommand(new InputForm([
                new FormField('name', new Span(new Position(5, 10), 10)),
                new FormField('city', new Span(new Position(6, 10), 10)),
            ])),
            'read a form of 2 field(s)',
        ];
        yield 'calling a service' => [
            static fn() => new ServiceCallCommand('https://example.org/', CallMode::Direct),
            'call https://example.org/ (Direct)',
        ];
    }

    /**
     * @param \Closure(): Command $command
     */
    #[DataProvider('commands')]
    public function testIsSentAsWhatTheGatewayDoesWithIt(\Closure $command, string $sent): void
    {
        self::assertSame($sent, $command()->sendWith(new DescribedCommand()));
    }
}
