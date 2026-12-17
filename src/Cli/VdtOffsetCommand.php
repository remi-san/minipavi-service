<?php

declare(strict_types=1);

namespace MiniPaviService\Cli;

use MiniPaviService\InvalidValueException;
use MiniPaviService\Io\FileReader;
use MiniPaviService\Io\Files;
use MiniPaviService\Io\FileWriter;
use MiniPaviService\Minitel\ScreenSize;
use MiniPaviService\Vdt\Offset;
use MiniPaviService\Vdt\Screen\Screen;
use MiniPaviService\Vdt\Vdt;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Moves the content of a Videotex (.vdt) page by x columns and y rows (Offset::apply()): x
 * moves right (negative: left), y moves down (negative: up), by a whole screen at most
 * (-40..40, -24..24). The result goes to the output file, or to the standard output; input
 * "-" reads the standard input. With --preview, the screen is printed as text, before and
 * after: instead of the moved page on the standard output, and as well as the output file,
 * which is still written. A page that scrolls (roll mode) can't be moved: it fails.
 */
#[AsCommand(
    name: 'vdt-offset',
    description: 'Moves a Videotex page x columns right and y rows down (negative: left, up)',
)]
final class VdtOffsetCommand extends Command
{
    /**
     * @param FileReader $reader reads the input file (php://stdin for "-")
     * @param FileWriter $writer writes the output file
     */
    public function __construct(
        private readonly FileReader $reader = new Files(),
        private readonly FileWriter $writer = new Files(),
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addArgument(
                'input',
                InputArgument::REQUIRED,
                description: 'The Videotex file (- reads the standard input)',
            )
            ->addArgument(
                'x',
                InputArgument::REQUIRED,
                description: 'Columns to move right (negative: left), -' . ScreenSize::COLS . ' to ' . ScreenSize::COLS,
            )
            ->addArgument(
                'y',
                InputArgument::REQUIRED,
                description: 'Rows to move down (negative: up), -' . ScreenSize::ROWS . ' to ' . ScreenSize::ROWS,
            )
            ->addArgument(
                'output',
                InputArgument::OPTIONAL,
                description: 'The file to write (default: the standard output, unless --preview)',
            )
            ->addOption(
                'preview',
                shortcut: null,
                mode: InputOption::VALUE_NONE,
                description: 'Prints the screen as text, before and after (the output file is still written)',
            )
            ->setHelp(
                "With <info>--preview</info>, the screen is printed as text, before and after: with an output file, the file is written too; without one, only the preview is printed (not the moved page).\n\nNegative numbers are read as options: put <info>--</info> before the arguments, e.g. <info>vdt-offset -- background.vdt 8 -2</info>",
            );
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $file = Input::string($input, argument: 'input');
        $errors = ErrorOutput::of($input, $output);
        try {
            [$x, $y] = [self::int($input, name: 'x'), self::int($input, name: 'y')];
            $offset = new Offset($x, $y);
        } catch (\UnexpectedValueException|InvalidValueException $e) {
            return $errors->fail($e->getMessage());
        }

        $bytes = $this->reader->read($file === '-' ? 'php://stdin' : $file);
        if ($bytes === null) {
            return $errors->fail("cannot read {$file}");
        }
        try {
            $vdt = new Vdt($bytes);
            $moved = $offset->apply($vdt);
        } catch (InvalidValueException $e) {
            return $errors->fail("{$file}: {$e->getMessage()}");
        }

        $target = $input->getArgument('output');
        if (\is_string($target) && !$this->writer->write($target, $moved->toString())) {
            return $errors->fail("cannot write {$target}");
        }
        if ($input->getOption('preview') === true) {
            $output->write(
                "Before:\n" . Screen::of($vdt)->preview() . "After ({$x}, {$y}):\n" . Screen::of($moved)->preview(),
                newline: false,
                options: OutputInterface::OUTPUT_RAW,
            );

            return self::SUCCESS;
        }
        if (!\is_string($target)) {
            $output->write($moved->toString(), newline: false, options: OutputInterface::OUTPUT_RAW);
        }

        return self::SUCCESS;
    }

    /**
     * The integer an argument gives
     *
     * @throws \UnexpectedValueException if it isn't an integer
     */
    private static function int(InputInterface $input, string $name): int
    {
        $value = Input::string($input, $name);
        // \z, as $ allows a final newline
        if (!preg_match('/^-?\d+\z/', $value)) {
            throw new \UnexpectedValueException("{$name} must be an integer, not {$value}");
        }

        return (int) $value;
    }
}
