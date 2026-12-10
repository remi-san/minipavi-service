<?php

declare(strict_types=1);

namespace MiniPaviService\Tests\Page\Building;

use MiniPaviService\Page\Building\AttributeValues;
use MiniPaviService\Page\Building\PageXmlException;
use MiniPaviService\Page\Building\Placement;
use MiniPaviService\Page\Building\Rows;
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

    public function testThePageAcceptsWhatRefusesALoop(): void
    {
        $this->expectNotToPerformAssertions();

        Placement::page()->refuseInLoop();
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
     * @return iterable<string, array{Placement}>
     */
    public static function withoutSignatureBefore(): iterable
    {
        yield 'first on the page' => [Placement::page()];
        yield 'on the page after others' => [Placement::page(['text', 'line'])];
        yield 'in a loop after others' => [Placement::loop(['text'])];
        yield 'when an item is drawn' => [Placement::loopItem(new Rows(first: 5))];
    }

    #[DataProvider('withoutSignatureBefore')]
    public function testTheFirstOfItsTagIsAccepted(Placement $placement): void
    {
        $this->expectNotToPerformAssertions();

        $placement->refuseSecond('signature');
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
