<?php

declare(strict_types=1);

namespace MiniPaviService\Cli;

use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Formatter\OutputFormatter;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Where the commands report errors: the standard error, a message per line, written as is
 * (not read as the console's <tags>, e.g. the <image> of an error in a page)
 *
 * @internal
 */
final readonly class ErrorOutput
{
    private function __construct(
        private OutputInterface $errors,
    ) {}

    /**
     * The error output of a command run with this input and output
     */
    public static function of(InputInterface $input, OutputInterface $output): self
    {
        return new self((new SymfonyStyle($input, $output))->getErrorStyle());
    }

    /**
     * Reports an error the command goes on after (e.g. one page of those it checks)
     */
    public function report(string $message): void
    {
        $this->errors->writeln(OutputFormatter::escape($message));
    }

    /**
     * Reports the error the command stops at, and gives its exit code: Command::FAILURE
     */
    public function fail(string $message): int
    {
        $this->report($message);

        return Command::FAILURE;
    }
}
