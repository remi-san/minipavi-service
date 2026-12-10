<?php

declare(strict_types=1);

namespace MiniPaviService\Cli;

use MiniPaviService\Io\FileFinder;
use MiniPaviService\Io\FileReader;
use MiniPaviService\Io\Files;
use MiniPaviService\Message\MessagesException;
use MiniPaviService\Page\Building\PageXmlException;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Checks pages, for CI: parses every page (XML file whose root is <page>) of the paths given,
 * files or folders (with their subfolders), as the service does, so that their errors (bad
 * XML, unknown element, missing .vdt file...) are found before the screen is shown. Other XML
 * files (e.g. messages.xml) are skipped. Fails if a page has an error, or if there is no page.
 */
#[AsCommand(name: 'lint', description: 'Checks the pages of the files and folders given; fails on an error')]
final class LintCommand extends Command
{
    /**
     * @param FileFinder $finder finds the files of the paths given
     * @param FileReader $files  reads the files of the command line: the pages and their
     *                           Videotex files, the service's messages
     */
    public function __construct(
        private readonly FileFinder $finder = new Files(),
        private readonly FileReader $files = new Files(),
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addArgument(
            'paths',
            InputArgument::REQUIRED | InputArgument::IS_ARRAY,
            description: 'Page files, or folders of pages (with their subfolders)',
        );
        PageParserOptions::addTo($this);
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $errors = ErrorOutput::of($input, $output);
        try {
            $parser = PageParserOptions::parser($input, $this->files);
        } catch (MessagesException|\UnexpectedValueException $e) {
            return $errors->fail($e->getMessage());
        }

        $pages = 0;
        $errorCount = 0;
        foreach (Input::strings($input, argument: 'paths') as $path) {
            $files = $this->finder->find($path, extension: 'xml');
            if ($files === null) {
                $errors->report("{$path}: not found");
                $errorCount++;
                continue;
            }
            foreach ($files as $file) {
                $xml = $this->files->read($file);
                if (!XmlRoot::isPage($xml)) {
                    continue;
                }
                $pages++;
                try {
                    $parser->parseFileContent($file, $xml ?? throw PageXmlException::fileNotFound($file));
                } catch (PageXmlException $e) {
                    $errors->report($e->getMessage());
                    $errorCount++;
                }
            }
        }

        if ($pages === 0 && $errorCount === 0) {
            return $errors->fail('No page found');
        }
        $output->writeln(
            "{$pages} page"
            . ($pages === 1 ? '' : 's')
            . " checked, {$errorCount} error"
            . ($errorCount === 1 ? '' : 's'),
        );

        return $errorCount === 0 ? self::SUCCESS : self::FAILURE;
    }
}
