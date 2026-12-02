<?php

declare(strict_types=1);

namespace MiniPaviService\Tests\Cli;

use MiniPaviService\Cli\ErrorOutput;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;
use Symfony\Component\Console\Output\ConsoleOutput;

#[CoversClass(ErrorOutput::class)]
final class ErrorOutputTest extends TestCase
{
    public function testReportsAnErrorOnALineAsItIs(): void
    {
        $output = new BufferedOutput();
        $errors = ErrorOutput::of(new ArrayInput([]), $output);

        // Not read as the console's tags: <info> would be a style, </> would close one
        $errors->report('home.xml line 2: <info>x</info> </>: not a text');
        $errors->report('menu.xml: not found');

        self::assertSame("home.xml line 2: <info>x</info> </>: not a text\nmenu.xml: not found\n", $output->fetch());
    }

    public function testFailsWithTheErrorReported(): void
    {
        $output = new BufferedOutput();

        self::assertSame(Command::FAILURE, ErrorOutput::of(new ArrayInput([]), $output)->fail('cannot read a.vdt'));
        self::assertSame("cannot read a.vdt\n", $output->fetch());
    }

    public function testReportsOnTheErrorOutputOfAConsole(): void
    {
        $console = new ConsoleOutput();
        $stderr = new BufferedOutput();
        $console->setErrorOutput($stderr);

        ErrorOutput::of(new ArrayInput([]), $console)->report('menu.xml: not found');

        self::assertSame("menu.xml: not found\n", $stderr->fetch());
    }
}
