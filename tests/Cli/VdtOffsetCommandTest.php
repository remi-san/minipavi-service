<?php

declare(strict_types=1);

namespace MiniPaviService\Tests\Cli;

use MiniPaviService\Cli\VdtOffsetCommand;
use MiniPaviService\Io\FileWriter;
use MiniPaviService\Tests\Support\Page\MemoryFiles;
use MiniPaviService\Tests\Support\Vdt\VdtFixtures;
use MiniPaviService\Vdt\Offset;
use MiniPaviService\Vdt\Screen\Screen;
use MiniPaviService\Vdt\Vdt;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Exception\RuntimeException;
use Symfony\Component\Console\Tester\CommandTester;

#[CoversClass(VdtOffsetCommand::class)]
final class VdtOffsetCommandTest extends TestCase
{
    private MemoryFiles $files;

    private CommandTester $tester;

    protected function setUp(): void
    {
        $this->files = new MemoryFiles([
            'background.vdt' => (string) file_get_contents(VdtFixtures::FOLDER . '/background.vdt'),
        ]);
        $this->tester = new CommandTester(new VdtOffsetCommand($this->files, $this->files));
    }

    public function testWritesTheMovedPage(): void
    {
        self::assertSame(Command::SUCCESS, $this->tester->execute([
            'input' => 'background.vdt',
            'x' => '8',
            'y' => '-2',
        ]));
        self::assertSame(
            (string) file_get_contents(VdtFixtures::FOLDER . '/background.offset_8_-2.vdt'),
            $this->tester->getDisplay(),
        );
        self::assertSame([], $this->files->written);
    }

    public function testWritesTheMovedPageToTheOutputFile(): void
    {
        self::assertSame(Command::SUCCESS, $this->tester->execute([
            'input' => 'background.vdt',
            'x' => '8',
            'y' => '-2',
            'output' => 'moved.vdt',
        ]));
        self::assertSame(
            ['moved.vdt' => (string) file_get_contents(VdtFixtures::FOLDER . '/background.offset_8_-2.vdt')],
            $this->files->written,
        );
        self::assertSame('', $this->tester->getDisplay());
    }

    public function testReadsTheStandardInputForADash(): void
    {
        $files = new MemoryFiles(['php://stdin' => "\x1F\x41\x41AB"]);
        $tester = new CommandTester(new VdtOffsetCommand($files, $files));

        self::assertSame(Command::SUCCESS, $tester->execute(['input' => '-', 'x' => '2', 'y' => '1']));
        self::assertSame(['php://stdin'], $files->read);
        self::assertSame(
            (new Offset(2, 1))
                ->apply(new Vdt("\x1F\x41\x41AB"))
                ->toString(),
            $tester->getDisplay(),
        );
    }

    public function testPreviewsTheScreenBeforeAndAfter(): void
    {
        $vdt = VdtFixtures::content('background');

        self::assertSame(Command::SUCCESS, $this->tester->execute([
            'input' => 'background.vdt',
            'x' => '8',
            'y' => '-2',
            '--preview' => true,
        ]));
        self::assertSame(
            "Before:\n" . Screen::of($vdt)->preview() . "After (8, -2):\n"
                . Screen::of((new Offset(8, -2))->apply($vdt))->preview(),
            $this->tester->getDisplay(),
        );
        self::assertSame([], $this->files->written);
    }

    public function testWritesTheOutputFileAndPreviewsTheScreen(): void
    {
        $vdt = VdtFixtures::content('background');

        self::assertSame(Command::SUCCESS, $this->tester->execute([
            'input' => 'background.vdt',
            'x' => '8',
            'y' => '-2',
            'output' => 'moved.vdt',
            '--preview' => true,
        ]));
        self::assertSame(
            ['moved.vdt' => (string) file_get_contents(VdtFixtures::FOLDER . '/background.offset_8_-2.vdt')],
            $this->files->written,
        );
        self::assertSame(
            "Before:\n" . Screen::of($vdt)->preview() . "After (8, -2):\n"
                . Screen::of((new Offset(8, -2))->apply($vdt))->preview(),
            $this->tester->getDisplay(),
        );
    }

    public function testFailsWithoutAPreviewOnAnOutputFileItCannotWrite(): void
    {
        $tester = new CommandTester(new VdtOffsetCommand($this->files, new class implements FileWriter {
            public function write(string $file, string $content): bool
            {
                return false;
            }
        }));

        self::assertSame(Command::FAILURE, $tester->execute([
            'input' => 'background.vdt',
            'x' => '1',
            'y' => '1',
            'output' => 'moved.vdt',
            '--preview' => true,
        ], ['capture_stderr_separately' => true]));
        self::assertSame("cannot write moved.vdt\n", $tester->getErrorOutput());
        self::assertSame('', $tester->getDisplay());
    }

    public function testFailsOnAFileItCannotRead(): void
    {
        self::assertSame(Command::FAILURE, $this->tester->execute([
            'input' => 'missing.vdt',
            'x' => '1',
            'y' => '1',
        ], ['capture_stderr_separately' => true]));
        self::assertSame("cannot read missing.vdt\n", $this->tester->getErrorOutput());
        self::assertSame('', $this->tester->getDisplay());
    }

    public function testFailsOnAnOutputFileItCannotWrite(): void
    {
        $tester = new CommandTester(new VdtOffsetCommand($this->files, new class implements FileWriter {
            public function write(string $file, string $content): bool
            {
                return false;
            }
        }));

        self::assertSame(Command::FAILURE, $tester->execute([
            'input' => 'background.vdt',
            'x' => '1',
            'y' => '1',
            'output' => 'moved.vdt',
        ], ['capture_stderr_separately' => true]));
        self::assertSame("cannot write moved.vdt\n", $tester->getErrorOutput());
        self::assertSame('', $tester->getDisplay());
    }

    public function testNeedsXAndY(): void
    {
        $this->expectException(RuntimeException::class);

        $this->tester->execute(['input' => 'a.vdt', 'x' => '1']);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function notIntegers(): iterable
    {
        yield 'a word' => ['one'];
        yield 'something after it' => ['12abc'];
        yield 'something before it' => ['abc12'];
        yield 'two numbers' => ['1 2'];
        yield 'spaces around it' => [' 12 '];
        yield 'a final newline' => ["12\n"];
        yield 'a sign alone' => ['-'];
        yield 'a decimal' => ['1.5'];
    }

    #[DataProvider('notIntegers')]
    public function testRefusesAnOffsetThatIsNotAnInteger(string $offset): void
    {
        self::assertSame(Command::FAILURE, $this->tester->execute([
            'input' => 'background.vdt',
            'x' => $offset,
            'y' => '1',
        ], ['capture_stderr_separately' => true]));
        self::assertSame("x must be an integer, not {$offset}\n", $this->tester->getErrorOutput());
        self::assertSame('', $this->tester->getDisplay());
    }

    public function testRefusesAYOffsetThatIsNotAnInteger(): void
    {
        self::assertSame(Command::FAILURE, $this->tester->execute([
            'input' => 'background.vdt',
            'x' => '1',
            'y' => '2abc',
        ], ['capture_stderr_separately' => true]));
        self::assertSame("y must be an integer, not 2abc\n", $this->tester->getErrorOutput());
        self::assertSame('', $this->tester->getDisplay());
    }

    /**
     * @return iterable<string, array{string, string, string}>
     */
    public static function offsetsOffTheScreen(): iterable
    {
        yield 'one column past the left' => ['-41', '0', 'x must be from -40 to 40, not -41'];
        yield 'one column past the right' => ['41', '0', 'x must be from -40 to 40, not 41'];
        yield 'one row past the top' => ['0', '-25', 'y must be from -24 to 24, not -25'];
        yield 'one row past the bottom' => ['0', '25', 'y must be from -24 to 24, not 25'];
        yield 'the largest integer' => [
            '9223372036854775807',
            '0',
            'x must be from -40 to 40, not 9223372036854775807',
        ];
    }

    #[DataProvider('offsetsOffTheScreen')]
    public function testRefusesAnOffsetThatMovesThePageOffTheScreen(string $x, string $y, string $error): void
    {
        self::assertSame(Command::FAILURE, $this->tester->execute([
            'input' => 'background.vdt',
            'x' => $x,
            'y' => $y,
            'output' => 'moved.vdt',
        ], ['capture_stderr_separately' => true]));
        self::assertSame("{$error}\n", $this->tester->getErrorOutput());
        self::assertSame('', $this->tester->getDisplay());
        self::assertSame([], $this->files->written);
    }

    public function testRefusesAPagePast7Bits(): void
    {
        $files = new MemoryFiles(['pic.vdt' => "A\xC1B\xE9"]);
        $tester = new CommandTester(new VdtOffsetCommand($files, $files));

        self::assertSame(Command::FAILURE, $tester->execute([
            'input' => 'pic.vdt',
            'x' => '2',
            'y' => '1',
            'output' => 'moved.vdt',
        ], ['capture_stderr_separately' => true]));
        self::assertSame(
            "pic.vdt: Videotex is sent in 7 bits: 0xC1 at offset 1, which the gateway would send as ?\n",
            $tester->getErrorOutput(),
        );
        self::assertSame('', $tester->getDisplay());
        self::assertSame([], $files->written);
    }

    public function testRefusesAPageThatScrolls(): void
    {
        // Roll mode, L1 on row 24, then CR LF and L2: the screen scrolls
        $files = new MemoryFiles(['scrolling.vdt' => "\x1B\x3A\x69\x43\x1F\x58\x41L1\x0D\x0AL2"]);
        $tester = new CommandTester(new VdtOffsetCommand($files, $files));

        self::assertSame(Command::FAILURE, $tester->execute([
            'input' => 'scrolling.vdt',
            'x' => '2',
            'y' => '-1',
            'output' => 'moved.vdt',
        ], ['capture_stderr_separately' => true]));
        self::assertSame(
            "scrolling.vdt: Content that scrolls (roll mode) can't be moved: a Minitel scrolls the whole screen\n",
            $tester->getErrorOutput(),
        );
        self::assertSame('', $tester->getDisplay());
        self::assertSame([], $files->written);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function offsetsOfAWholeScreen(): iterable
    {
        yield 'a whole screen left' => ['-40', '0'];
        yield 'a whole screen right' => ['40', '0'];
        yield 'a whole screen up' => ['0', '-24'];
        yield 'a whole screen down' => ['0', '24'];
    }

    #[DataProvider('offsetsOfAWholeScreen')]
    public function testMovesThePageAWholeScreenAway(string $x, string $y): void
    {
        self::assertSame(Command::SUCCESS, $this->tester->execute([
            'input' => 'background.vdt',
            'x' => $x,
            'y' => $y,
        ]));
        self::assertSame(
            (new Offset((int) $x, (int) $y))
                ->apply(new Vdt((string) file_get_contents(VdtFixtures::FOLDER . '/background.vdt')))
                ->toString(),
            $this->tester->getDisplay(),
        );
    }

    public function testHelpGivesHowFarItMoves(): void
    {
        $definition = (new VdtOffsetCommand())->getDefinition();

        self::assertSame(
            'Columns to move right (negative: left), -40 to 40',
            $definition->getArgument('x')->getDescription(),
        );
        self::assertSame(
            'Rows to move down (negative: up), -24 to 24',
            $definition->getArgument('y')->getDescription(),
        );
    }
}
