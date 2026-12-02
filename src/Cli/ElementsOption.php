<?php

declare(strict_types=1);

namespace MiniPaviService\Cli;

use MiniPaviService\Io\FileReader;
use MiniPaviService\Message\Messages;
use MiniPaviService\Page\Parser\PageElements;
use MiniPaviService\Page\Parser\PageXmlParser;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;

/**
 * The --elements option of the commands reading pages: a PHP file returning all the display
 * elements of the pages, the PageElements the service gives PageXmlParser (e.g. an ElementSets
 * of StandardElements and its own), which its container can require too; without it, the
 * framework's (StandardElements)
 */
final readonly class ElementsOption
{
    private const NAME = 'elements';

    /**
     * Adds the option to the command
     */
    public static function addTo(Command $command): void
    {
        $command->addOption(
            self::NAME,
            shortcut: null,
            mode: InputOption::VALUE_REQUIRED,
            description: 'A PHP file returning all the display elements of the pages (a PageElements)',
        );
    }

    /**
     * The parser of the pages, with the elements of the file (or the framework's), and the
     * messages given
     *
     * @param FileReader $files reads the pages and their Videotex files
     *
     * @throws \UnexpectedValueException if the file can't be read, doesn't return a
     *                                   PageElements, or gives an element whose tag is taken
     */
    public static function parser(InputInterface $input, Messages $messages, FileReader $files): PageXmlParser
    {
        $file = $input->getOption(self::NAME);
        if (!\is_string($file)) {
            return new PageXmlParser($messages, files: $files);
        }
        $elements = self::elements($file);
        try {
            return new PageXmlParser($messages, $elements, $files);
        } catch (\LogicException $e) {
            throw new \UnexpectedValueException("{$file}: {$e->getMessage()}", previous: $e);
        }
    }

    /**
     * The elements the file returns, loaded with the service's autoloader (the command runs in
     * the service). It is required from the disk, as PHP code, not read through a FileReader.
     *
     * @throws \UnexpectedValueException if the file can't be read, or doesn't return a
     *                                   PageElements
     */
    private static function elements(string $file): PageElements
    {
        if (!is_file($file) || !is_readable($file)) {
            throw new \UnexpectedValueException("{$file}: file not found");
        }
        $elements = self::load($file);
        if (!$elements instanceof PageElements) {
            throw new \UnexpectedValueException(
                "{$file}: returns " . get_debug_type($elements) . ', not a PageElements',
            );
        }

        return $elements;
    }

    /**
     * What the file returns; in a static method of its own, so that the file sees only $file
     */
    private static function load(string $file): mixed
    {
        return require $file;
    }
}
