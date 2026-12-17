<?php

declare(strict_types=1);

namespace MiniPaviService\Tests\Page\Parser;

use MiniPaviService\Message\MessagesXmlParser;
use MiniPaviService\Minitel\Terminal;
use MiniPaviService\Page\Building\AttributeValues;
use MiniPaviService\Page\Building\PageXmlException;
use MiniPaviService\Page\Building\Placement;
use MiniPaviService\Page\Display\Background;
use MiniPaviService\Page\Display\Display;
use MiniPaviService\Page\Display\Element;
use MiniPaviService\Page\Display\Image;
use MiniPaviService\Page\MinitelPage;
use MiniPaviService\Page\Parser\Element\BackgroundBuilder;
use MiniPaviService\Page\Parser\Element\EndKeyBuilder;
use MiniPaviService\Page\Parser\Element\ImageBuilder;
use MiniPaviService\Page\Parser\Element\KeyBuilder;
use MiniPaviService\Page\Parser\Element\LineBuilder;
use MiniPaviService\Page\Parser\Element\TextBuilder;
use MiniPaviService\Page\Parser\ElementFactory;
use MiniPaviService\Page\Parser\PageFiles;
use MiniPaviService\Page\Parser\PageMessages;
use MiniPaviService\Page\Parser\PageSettings;
use MiniPaviService\Page\Parser\PageType;
use MiniPaviService\Page\Parser\PageXmlParser;
use MiniPaviService\Page\Parser\StandardElement;
use MiniPaviService\Page\Parser\StandardElements;
use MiniPaviService\Page\Parser\Tag\ElementTagParser;
use MiniPaviService\Page\Parser\Tag\NodesParser;
use MiniPaviService\Page\Parser\Tag\ParsedNodes;
use MiniPaviService\Page\Parser\Tag\TagPosition;
use MiniPaviService\Page\Parser\Tag\XmlTag;
use MiniPaviService\Page\Setup;
use MiniPaviService\Page\StaticContent;
use MiniPaviService\Page\Template\ElementNode;
use MiniPaviService\Page\Template\Nodes;
use MiniPaviService\Page\Template\TemplateException;
use MiniPaviService\Page\TemplateContent;
use MiniPaviService\Tests\Support\Page\MemoryFiles;
use MiniPaviService\Tests\Support\Page\ParsedPages;
use MiniPaviService\Tests\Support\Vdt\ScreenRows;
use MiniPaviService\Xml\XmlElements;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The files a page reads: the page itself, and its Videotex files
 */
#[CoversClass(AttributeValues::class)]
#[CoversClass(Background::class)]
#[CoversClass(Display::class)]
#[CoversClass(Image::class)]
#[CoversClass(Placement::class)]
#[CoversClass(MinitelPage::class)]
#[CoversClass(ElementFactory::class)]
#[CoversClass(BackgroundBuilder::class)]
#[CoversClass(EndKeyBuilder::class)]
#[CoversClass(ImageBuilder::class)]
#[CoversClass(KeyBuilder::class)]
#[CoversClass(LineBuilder::class)]
#[CoversClass(TextBuilder::class)]
#[CoversClass(PageFiles::class)]
#[CoversClass(PageMessages::class)]
#[CoversClass(PageSettings::class)]
#[CoversClass(PageType::class)]
#[CoversClass(PageXmlParser::class)]
#[CoversClass(PageXmlException::class)]
#[CoversClass(StandardElement::class)]
#[CoversClass(StandardElements::class)]
#[CoversClass(ElementTagParser::class)]
#[CoversClass(NodesParser::class)]
#[CoversClass(ParsedNodes::class)]
#[CoversClass(TagPosition::class)]
#[CoversClass(XmlTag::class)]
#[CoversClass(Setup::class)]
#[CoversClass(StaticContent::class)]
#[CoversClass(TemplateContent::class)]
#[CoversClass(ElementNode::class)]
#[CoversClass(Nodes::class)]
#[CoversClass(XmlElements::class)]
final class PageFilesTest extends TestCase
{
    private ParsedPages $pages;

    protected function setUp(): void
    {
        $this->pages = new ParsedPages();
    }

    public function testTemplateReadsEachImageOnce(): void
    {
        $files = new MemoryFiles([
            '/pages/home.xml' => '<page type="template"><image row="{{row}}">images/logo.vdt</image></page>',
            '/pages/images/logo.vdt' => 'ok',
        ]);
        $page = (new PageXmlParser((new MessagesXmlParser())->defaults(), files: $files))->parseFile('/pages/home.xml');

        $page->display(new Terminal(), ['row' => 3]);
        $vdt = $page->display(new Terminal(), ['row' => 5]);

        self::assertSame([' 5|ok                                      |'], ScreenRows::drawn($vdt));
        self::assertSame(['/pages/home.xml', '/pages/images/logo.vdt'], $files->read);
    }

    public function testTemplateReadsEachBackgroundOnce(): void
    {
        $files = new MemoryFiles([
            '/pages/home.xml' => '<page type="template"><background>images/logo.vdt</background></page>',
            '/pages/images/logo.vdt' => 'ok',
        ]);
        $page = (new PageXmlParser((new MessagesXmlParser())->defaults(), files: $files))->parseFile('/pages/home.xml');

        $page->display(new Terminal());
        $vdt = $page->display(new Terminal());

        self::assertSame([' 1|ok                                      |'], ScreenRows::drawn($vdt));
        self::assertSame(['/pages/home.xml', '/pages/images/logo.vdt'], $files->read);
    }

    public function testFileOfABackgroundAndAnImageIsReadOnce(): void
    {
        $files = new MemoryFiles([
            '/pages/home.xml' =>
                '<page type="template"><background>images/logo.vdt</background>'
                    . '<image row="{{row}}">images/logo.vdt</image></page>',
            '/pages/images/logo.vdt' => 'ok',
        ]);
        $page = (new PageXmlParser((new MessagesXmlParser())->defaults(), files: $files))->parseFile('/pages/home.xml');

        $vdt = $page->display(new Terminal(), ['row' => 3]);

        self::assertSame(
            [' 1|ok                                      |', ' 3|ok                                      |'],
            ScreenRows::drawn($vdt),
        );
        self::assertSame(['/pages/home.xml', '/pages/images/logo.vdt'], $files->read);
    }

    public function testImageAtTheSamePlaceIsMovedOnce(): void
    {
        $builder = new ImageBuilder(new PageFiles('/pages', new MemoryFiles(['/pages/images/logo.vdt' => 'ok'])));
        $place = static fn(string $row, string $col): Element => $builder->build(
            new AttributeValues(['row' => $row, 'col' => $col]),
            'images/logo.vdt',
            Placement::page(),
        );

        $image = $place('3', col: '2');

        self::assertSame($image, $place('3', col: '2'));
        self::assertNotSame($image, $place('4', col: '2'));
        self::assertNotSame($image, $place('3', col: '5'));
    }

    public function testImageRepeatedInAForeachIsDrawnAtEachItem(): void
    {
        $page = $this->pages->parse(
            '<page type="template"><foreach items="xs" as="x" row="5" step="3">'
            . '<image row="0">images/logo.vdt</image></foreach></page>',
        );

        $page->display(new Terminal(), ['xs' => [1, 2]]);

        self::assertSame(
            [
                ' 5|##                                      |',
                ' 6|ok                                      |',
                ' 8|##                                      |',
                ' 9|ok                                      |',
            ],
            ScreenRows::drawn($page->display(new Terminal(), ['xs' => [1, 2]])),
        );
    }

    public function testReadsThePageAndItsVideotexFilesThroughItsFileReader(): void
    {
        $files = new MemoryFiles([
            '/pages/home.xml' => '<page type="static"><image row="3" col="2">images/logo.vdt</image></page>',
            '/pages/images/logo.vdt' => 'ok',
        ]);
        $parser = new PageXmlParser((new MessagesXmlParser())->defaults(), files: $files);

        $page = $parser->parseFile('/pages/home.xml');

        self::assertSame(
            [' 3| ok                                     |'],
            ScreenRows::drawn($page->display(new Terminal())),
        );
        self::assertSame(['/pages/home.xml', '/pages/images/logo.vdt'], $files->read);
    }

    public function testPageItsFileReaderDoesntHaveIsNotFound(): void
    {
        $parser = new PageXmlParser((new MessagesXmlParser())->defaults(), files: new MemoryFiles([]));

        $this->expectException(PageXmlException::class);
        $this->expectExceptionMessage('/pages/home.xml: file not found');

        $parser->parseFile('/pages/home.xml');
    }

    public function testContentOfAFileReadAlreadyIsParsedWithTheFilesOfItsFolder(): void
    {
        $files = new MemoryFiles(['/pages/images/logo.vdt' => 'ok']);
        $parser = new PageXmlParser((new MessagesXmlParser())->defaults(), files: $files);

        $page = $parser->parseFileContent(
            '/pages/home.xml',
            '<page type="static"><image row="3" col="2">images/logo.vdt</image></page>',
        );

        self::assertSame(
            [' 3| ok                                     |'],
            ScreenRows::drawn($page->display(new Terminal())),
        );
        self::assertSame(['/pages/images/logo.vdt'], $files->read);
    }

    public function testErrorsOfTheContentOfAFileReadAlreadyGiveTheFile(): void
    {
        $parser = new PageXmlParser((new MessagesXmlParser())->defaults(), files: new MemoryFiles([]));

        $this->expectException(PageXmlException::class);
        $this->expectExceptionMessage('home.xml line 1: ');

        $parser->parseFileContent('/pages/home.xml', '<page type="static"><unknown/></page>');
    }

    public function testParseFileReadsFilesFromTheFolderOfThePage(): void
    {
        $page = $this->pages->file(ParsedPages::FOLDER . '/logo.xml');

        self::assertSame(
            [' 1|##                                      |', ' 2|ok                                      |'],
            ScreenRows::drawn($page->display(new Terminal())),
        );
    }

    public function testMissingImageGivesThePageAndLine(): void
    {
        $this->expectException(PageXmlException::class);
        $this->expectExceptionMessage(
            'f.xml line 2: <image>: Videotex file not found: ' . ParsedPages::FOLDER . '/images/missing.vdt',
        );

        $this->pages->parse("<page type=\"static\">\n<image>images/missing.vdt</image></page>", name: 'f.xml');
    }

    public function testParseFileThrowsWhenTheFileIsMissing(): void
    {
        $this->expectException(PageXmlException::class);
        $this->expectExceptionMessage('missing.xml: file not found');

        $this->pages->file(ParsedPages::FOLDER . '/missing.xml');
    }

    public function testTemplateFileOutsideTheFolderIsRefusedAtDisplay(): void
    {
        $page = $this->pages->parse('<page type="template"><image>{{file}}</image></page>');

        $this->expectException(TemplateException::class);
        $this->expectExceptionMessage("only files from the page's folder or its subfolders");

        $page->display(new Terminal(), ['file' => 'images/../../secret.vdt']);
    }

    public function testTemplateImageWithANulByteIsNotFound(): void
    {
        $page = $this->pages->parse("<page type=\"template\">\n<image>{{file}}</image></page>", name: 'f.xml');

        $this->expectException(TemplateException::class);
        $this->expectExceptionMessage(
            'f.xml line 2: <image>: Videotex file not found: ' . ParsedPages::FOLDER . "/images/logo.vdt\0.vdt",
        );

        $page->display(new Terminal(), ['file' => "images/logo.vdt\0.vdt"]);
    }

    public function testTemplateImageNamingAFolderIsNotFound(): void
    {
        $page = $this->pages->parse("<page type=\"template\">\n<image>{{file}}</image></page>", name: 'f.xml');

        $this->expectException(TemplateException::class);
        $this->expectExceptionMessage(
            'f.xml line 2: <image>: Videotex file not found: ' . ParsedPages::FOLDER . '/images',
        );

        $page->display(new Terminal(), ['file' => 'images']);
    }

    public function testTemplateImageThatCannotBeMovedGivesItsFile(): void
    {
        // The file comes from the data: the error names it, as the line can't, without the
        // spaces around it
        $page = $this->pages->parse(
            "<page type=\"template\">\n<image row=\"2\">\n  {{file}}\n</image></page>",
            name: 'f.xml',
        );

        $this->expectException(TemplateException::class);
        $this->expectExceptionMessage(
            "f.xml line 2: <image>: images/scrolling.vdt: Content that scrolls (roll mode) can't be moved",
        );

        $page->display(new Terminal(), ['file' => 'images/scrolling.vdt']);
    }
}
