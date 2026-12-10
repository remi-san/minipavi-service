<?php

declare(strict_types=1);

namespace MiniPaviService\Tests\Page\Building;

use MiniPaviService\Message\MessagesXmlParser;
use MiniPaviService\Minitel\Terminal;
use MiniPaviService\Page\Building\AttributeValues;
use MiniPaviService\Page\Building\PageXmlException;
use MiniPaviService\Page\Building\Placement;
use MiniPaviService\Page\Building\PlacementRule;
use MiniPaviService\Page\Building\Rows;
use MiniPaviService\Page\Parser\ElementSets;
use MiniPaviService\Page\Parser\PageXmlParser;
use MiniPaviService\Page\Parser\StandardElements;
use MiniPaviService\Tests\Support\Page\ParsedPages;
use MiniPaviService\Tests\Support\Page\RulesOnly;
use MiniPaviService\Tests\Support\Vdt\ScreenRows;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(Placement::class)]
final class PlacementTest extends TestCase
{
    public function testOnThePageRowIsTheRowOfThePage(): void
    {
        $attributes = new AttributeValues(['row' => '3', 'col' => '4']);

        self::assertSame($attributes, Placement::page()->placeByRow($attributes));
    }

    public function testInAnItemRowIsRelativeToItsFirstRow(): void
    {
        $item = Placement::loopItem(new Rows(first: 5));
        $placed = $item->placeByRow(new AttributeValues(['row' => '1', 'col' => '3']));

        self::assertSame([6, 3], [$placed->int('row', default: 0), $placed->int('col', default: 0)]);
        // Its first row by default
        self::assertSame(5, $item->placeByRow(new AttributeValues([]))->int('row', default: 0));
    }

    public function testInALoopWhenThePageIsReadRowIsLeftForTheItems(): void
    {
        // The rows of its items aren't known yet: row is checked when they are drawn, and the
        // element is on the last row, where an element of any size can be
        $placed = Placement::loop()->placeByRow(new AttributeValues(['row' => 'x', 'col' => '3']));

        self::assertSame([24, '3'], [$placed->int('row', default: 0), $placed->string('col')]);
    }

    /**
     * @return iterable<string, array{Placement}>
     */
    public static function placements(): iterable
    {
        yield 'on the page' => [Placement::page()];
        yield 'in a loop, when the page is read' => [Placement::loop()];
        yield 'in an item, when it is drawn' => [Placement::loopItem(new Rows(first: 5))];
    }

    /**
     * What a builder places by row, it can place wherever it is: nothing to fail on
     */
    #[DataProvider('placements')]
    public function testEveryPlacementPlacesByRow(Placement $placement): void
    {
        $placed = $placement->placeByRow(new AttributeValues(['row' => '2', 'col' => '3']));

        self::assertSame('3', $placed->string('col'));
    }

    /**
     * @return iterable<string, array{Placement}>
     */
    public static function inLoop(): iterable
    {
        yield 'when the page is read' => [Placement::loop()];
        yield 'when an item is drawn' => [Placement::loopItem(new Rows(first: 5))];
    }

    #[DataProvider('inLoop')]
    public function testALoopIsRefused(Placement $placement): void
    {
        $this->expectException(PageXmlException::class);
        $this->expectExceptionMessage('not inside <foreach>');

        $placement->refuseInLoop();
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function endKeyOnThePage(): iterable
    {
        yield 'first on the page' => ['<page type="static"><endkey/></page>'];
        yield 'on the page after others' => [
            '<page type="static"><text row="1">A</text><line row="2" length="3"/><endkey/></page>',
        ];
    }

    /**
     * An element drawn once per page (<endkey>), refused in a loop and after another of its
     * tag, is drawn on the page: alone, or after elements of other tags
     */
    #[DataProvider('endKeyOnThePage')]
    public function testAnElementDrawnOncePerPageIsDrawnOnThePage(string $xml): void
    {
        $page = (new ParsedPages())->parse($xml);

        self::assertContains(
            '24|             Connexion/fin              |',
            ScreenRows::drawn($page->display(new Terminal())),
        );
    }

    /**
     * A service's rule may refuse a second element of a tag without refusing a loop: the first
     * one in a <foreach>, after elements of other tags, is drawn for each item
     */
    public function testTheFirstOfItsTagInALoopIsDrawn(): void
    {
        $oncePerPageInLoopsToo = new class implements PlacementRule {
            public function tag(): string
            {
                return 'key';
            }

            public function check(Placement $placement): void
            {
                $placement->refuseSecond('key');
            }
        };
        $page = (new PageXmlParser(
            (new MessagesXmlParser())->defaults(),
            new ElementSets(new StandardElements(), new RulesOnly($oncePerPageInLoopsToo)),
        ))->parse(<<<'XML'
            <page type="template">
              <text row="1">Touches</text>
              <foreach items="keys" as="key" row="3"><line length="1"/><key col="2">{{key}}</key></foreach>
            </page>
            XML, ParsedPages::FOLDER, name: 'f.xml');

        self::assertSame(
            [
                ' 1|Touches' . str_repeat(' ', times: 33) . '|',
                ' 3|─  Envoi' . str_repeat(' ', times: 32) . '|',
                ' 4|─  Suite' . str_repeat(' ', times: 32) . '|',
            ],
            ScreenRows::drawn($page->display(new Terminal(), ['keys' => ['Envoi', 'Suite']])),
        );
    }

    /**
     * @return iterable<string, array{Placement}>
     */
    public static function afterSignature(): iterable
    {
        yield 'on the page' => [Placement::page(['text', 'signature', 'line'])];
        yield 'in a loop' => [Placement::loop(['signature'])];
    }

    #[DataProvider('afterSignature')]
    public function testASecondOfItsTagIsRefused(Placement $placement): void
    {
        $this->expectException(PageXmlException::class);
        $this->expectExceptionMessage('only one <signature> per page');

        $placement->refuseSecond('signature');
    }
}
