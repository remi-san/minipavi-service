<?php

declare(strict_types=1);

namespace MiniPaviService\Tests\Client\Html;

use MiniPaviService\Client\Html\HtmlField;
use MiniPaviService\Minitel\Position;
use MiniPaviService\Minitel\Span;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(HtmlField::class)]
final class HtmlFieldTest extends TestCase
{
    public function testIsEmptyAndNotMaskedByDefault(): void
    {
        $field = new HtmlField(new Span(new Position(2), length: 5));

        self::assertSame(['', false], [$field->text, $field->masked]);
    }
}
