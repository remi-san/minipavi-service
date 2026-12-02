<?php

declare(strict_types=1);

namespace MiniPaviService\Cli;

use MiniPaviService\Io\FileReader;
use MiniPaviService\Message\MessagesException;
use MiniPaviService\Page\Parser\PageXmlParser;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;

/**
 * The options of the commands reading pages, --messages and --elements, and the parser they
 * give: the pages are read as the service reads them
 *
 * @internal
 */
final readonly class PageParserOptions
{
    /**
     * Adds the options to the command
     */
    public static function addTo(Command $command): void
    {
        MessagesOption::addTo($command);
        ElementsOption::addTo($command);
    }

    /**
     * @param FileReader $files reads the service's messages file, the pages and their Videotex
     *                          files
     *
     * @throws MessagesException if the messages file can't be read
     * @throws \UnexpectedValueException if the elements file can't be read, doesn't return a
     *                                   PageElements, or gives an element whose tag is taken
     */
    public static function parser(InputInterface $input, FileReader $files): PageXmlParser
    {
        return ElementsOption::parser($input, MessagesOption::messages($input, $files), $files);
    }
}
