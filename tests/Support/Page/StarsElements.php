<?php

declare(strict_types=1);

namespace MiniPaviService\Tests\Support\Page;

use MiniPaviService\Message\Messages;
use MiniPaviService\Minitel\Color;
use MiniPaviService\Minitel\Position;
use MiniPaviService\Page\Building\AttributeValues;
use MiniPaviService\Page\Building\ElementBuilder;
use MiniPaviService\Page\Building\OncePerPage;
use MiniPaviService\Page\Building\Placement;
use MiniPaviService\Page\Display\Background;
use MiniPaviService\Page\Display\Element;
use MiniPaviService\Page\Display\Text;
use MiniPaviService\Page\Display\TextStyle;
use MiniPaviService\Page\Parser\PageElements;
use MiniPaviService\Page\Parser\PageFiles;

/**
 * Display elements of a service: <stars count="n" row="r" note end/>, a row of n stars (its
 * row relative to the item in a <foreach>; note and end, any text, unused),
 * <picture>file</picture>, a Videotex file of the page's folder (at its own place),
 * <signature/>, a text at the bottom of the page, once per page (not in a <foreach>), and
 * <broken row/>, whose builder fails; or, given a tag, one element of that tag, its name as a
 * text on row 1, without attributes
 */
final readonly class StarsElements implements PageElements
{
    public function __construct(
        private ?string $tag = null,
    ) {}

    public function builders(PageFiles $files, Messages $messages): array
    {
        if ($this->tag !== null) {
            $tag = $this->tag;

            return [self::builder(
                $tag,
                [],
                static fn() => new Text(
                    $tag,
                    new Position(1),
                    centered: false,
                    style: new TextStyle(Color::White, bg: null, size: null),
                    fill: false,
                ),
            )];
        }

        // Keyed by tag but the last, which the parser ignores (spread, a key before none would fail)
        return [
            'stars' => self::builder(
                'stars',
                ['count', 'row', 'note', 'end'],
                static fn(AttributeValues $attributes, string $text, Placement $placement) => new Text(
                    str_repeat('*', max(0, $attributes->int('count', default: 1))),
                    new Position($placement->placeByRow($attributes)->int('row', default: 1)),
                    centered: false,
                    style: new TextStyle(Color::White, bg: null, size: null),
                    fill: false,
                ),
            ),
            'picture' => self::builder(
                'picture',
                [],
                static fn(AttributeValues $attributes, string $text) => new Background($files->read($text)),
            ),
            'signature' => self::builder(
                'signature',
                [],
                static fn() => new Text(
                    'Signed',
                    new Position(24),
                    centered: false,
                    style: new TextStyle(Color::White, bg: null, size: null),
                    fill: false,
                ),
            ),
            // A bug in the service's code, not in the page
            self::builder(
                'broken',
                ['row'],
                static fn() => throw new \InvalidArgumentException('a bug building <broken>'),
            ),
        ];
    }

    public function placementRules(): array
    {
        return $this->tag === null ? [new OncePerPage('signature')] : [];
    }

    /**
     * @param list<string> $attributes
     * @param \Closure(AttributeValues, string, Placement): Element $build
     */
    private static function builder(string $tag, array $attributes, \Closure $build): ElementBuilder
    {
        return new class($tag, $attributes, $build) implements ElementBuilder {
            /**
             * @param list<string> $attributes
             * @param \Closure(AttributeValues, string, Placement): Element $build
             */
            public function __construct(
                private readonly string $tag,
                private readonly array $attributes,
                private readonly \Closure $build,
            ) {}

            public function tag(): string
            {
                return $this->tag;
            }

            public function attributes(): array
            {
                return $this->attributes;
            }

            public function build(AttributeValues $attributes, string $text, Placement $placement): Element
            {
                return ($this->build)($attributes, $text, $placement);
            }
        };
    }
}
