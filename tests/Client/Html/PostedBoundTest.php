<?php

declare(strict_types=1);

namespace MiniPaviService\Tests\Client\Html;

use MiniPaviService\Client\Html\PostedBound;
use MiniPaviService\Client\Html\PostedValues;
use MiniPaviService\Gateway\RefusedRequestException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Values posted back read within a bound, whatever it is (HtmlForm's is 32 KB:
 * HtmlClientPostedSizesTest)
 */
#[CoversClass(PostedBound::class)]
#[CoversClass(PostedValues::class)]
final class PostedBoundTest extends TestCase
{
    /**
     * The longest base64 read for a bound, each a whole number of 4 characters: that of the
     * bound's bytes, padded
     *
     * @return iterable<string, array{int, string}>
     */
    public static function longestBase64(): iterable
    {
        yield '3 bytes' => [3, base64_encode('abc')];
        yield '4 bytes' => [4, base64_encode('abcd')];
        yield '5 bytes' => [5, base64_encode('abcde')];
    }

    #[DataProvider('longestBase64')]
    public function testDecodesTheBase64OfTheBound(int $maxBytes, string $encoded): void
    {
        self::assertSame(
            base64_decode($encoded, strict: true),
            (new PostedBound($maxBytes))->base64(PostedValues::of(['screen' => $encoded]), 'screen'),
        );
    }

    #[DataProvider('longestBase64')]
    public function testDoesntDecodeLongerBase64(int $maxBytes, string $encoded): void
    {
        $longer = $encoded . 'AAAA';

        $this->expectException(RefusedRequestException::class);
        $this->expectExceptionMessage('Posted screen over ' . \strlen($encoded) . ' bytes: ' . \strlen($longer));

        (new PostedBound($maxBytes))->base64(PostedValues::of(['screen' => $longer]), 'screen');
    }

    public function testValueThatIsntBase64IsEmpty(): void
    {
        self::assertSame('', (new PostedBound(maxBytes: 3))->base64(PostedValues::of(['screen' => 'ab!']), 'screen'));
    }
}
