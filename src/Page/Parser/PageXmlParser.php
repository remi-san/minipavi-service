<?php

declare(strict_types=1);

namespace MiniPaviService\Page\Parser;

use MiniPaviService\Io\FileReader;
use MiniPaviService\Io\Files;
use MiniPaviService\Message\Messages;
use MiniPaviService\Page;
use MiniPaviService\Page\Building\PageXmlException;
use MiniPaviService\Page\MinitelPage;
use MiniPaviService\Page\Parser\Tag\NodesParser;
use MiniPaviService\Page\Parser\Tag\TagPosition;
use MiniPaviService\Page\StaticContent;
use MiniPaviService\Page\Template\Nodes;
use MiniPaviService\Page\Template\TemplateException;
use MiniPaviService\Page\TemplateContent;
use MiniPaviService\Xml\XmlDocument;
use MiniPaviService\Xml\XmlException;

/**
 * Reads a page XML file (format in the README) into a MinitelPage, static or a template as
 * its type says (PageType). Anything unknown or invalid throws a PageXmlException giving the
 * file and line.
 */
final readonly class PageXmlParser
{
    private PageMessages $messages;

    /**
     * @param Messages $messages the service's messages (e.g. MessagesXmlParser::defaults() for the
     *                           framework's only), which a page's <message> redefine
     * @param PageElements $elements all the display elements of the pages: the framework's
     *                               (StandardElements) by default, or those the service composes
     *                               (e.g. ElementSets of StandardElements and its own)
     * @param FileReader $files reads the page files and their Videotex files
     *
     * @throws \LogicException for an element whose tag is taken, by another element or by the
     *                         format (e.g. <if>): checked now, at boot, rather than when a page
     *                         is first parsed
     */
    public function __construct(
        Messages $messages,
        private PageElements $elements = new StandardElements(),
        private FileReader $files = new Files(),
    ) {
        $this->messages = new PageMessages($messages);
        NodesParser::check($this->elementsOf(new PageFiles('.', $this->files), $messages), file: 'PageXmlParser');
    }

    /**
     * Page from a file; <background> and <image> files are read from the same folder
     */
    public function parseFile(string $file): Page
    {
        return $this->parseFileContent($file, $this->files->read($file));
    }

    /**
     * Page from the content of a file, already read (e.g. by `minipavi lint`, to tell pages
     * from the other XML files); <background> and <image> files are read from the same folder
     *
     * @param ?string $xml the file's content, null if it couldn't be read (FileReader::read())
     */
    public function parseFileContent(string $file, ?string $xml): Page
    {
        if ($xml === null) {
            throw new PageXmlException("{$file}: file not found");
        }
        return $this->parse($xml, dirname($file), basename($file));
    }

    /**
     * Page from XML content.
     *
     * @param string $baseDir folder of the <background> and <image> files
     * @param string $name shown in error messages
     */
    public function parse(string $xml, string $baseDir, string $name = 'page'): Page
    {
        try {
            $root = XmlDocument::withRoot($xml, $name, root: 'page');
        } catch (XmlException $e) {
            throw new PageXmlException($e->getMessage(), previous: $e);
        }
        $settings = PageSettings::of($root, $name);
        $messages = $this->messages->of($root, $name);
        $parsed = NodesParser::standard(
            $this->elementsOf(new PageFiles($baseDir, $this->files), $messages),
            $name,
        )->parse($root, TagPosition::page(template: $settings->type->isTemplate()));

        $template = new TemplateContent(new Nodes($parsed->nodes));

        return new MinitelPage(
            $settings->type->isTemplate() ? $template : self::staticContent($template),
            $messages,
            $parsed->input,
            $settings->setup,
        );
    }

    /**
     * The display elements of a page
     */
    private function elementsOf(PageFiles $files, Messages $messages): ElementFactory
    {
        return ElementFactory::of($files, $messages, $this->elements);
    }

    /**
     * The content of a static page: its elements built now, so that their errors are found
     * when it is parsed
     *
     * @throws PageXmlException for an element that can't be built
     */
    private static function staticContent(TemplateContent $template): StaticContent
    {
        try {
            return new StaticContent($template->display([]));
        } catch (TemplateException $e) {
            throw new PageXmlException($e->getMessage(), previous: $e);
        }
    }
}
