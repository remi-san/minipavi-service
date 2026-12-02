<?php

declare(strict_types=1);

namespace MiniPaviService\Page\Parser;

use MiniPaviService\Message\Messages;
use MiniPaviService\Page\Building\ElementBuilder;
use MiniPaviService\Page\Parser\Element\BackgroundBuilder;
use MiniPaviService\Page\Parser\Element\EndKeyBuilder;
use MiniPaviService\Page\Parser\Element\ImageBuilder;
use MiniPaviService\Page\Parser\Element\KeyBuilder;
use MiniPaviService\Page\Parser\Element\LineBuilder;
use MiniPaviService\Page\Parser\Element\TextBuilder;

/**
 * A display element of the framework, by its tag: StandardElements has those of its cases
 */
enum StandardElement: string
{
    case Background = 'background';
    case Image = 'image';
    case Text = 'text';
    case Line = 'line';
    case Key = 'key';
    case EndKey = 'endkey';

    /**
     * The builder of the element, for a page
     *
     * @param PageFiles $files the files of the page's folder
     * @param Messages $messages the page's messages
     */
    public function builder(PageFiles $files, Messages $messages): ElementBuilder
    {
        return match ($this) {
            self::Background => new BackgroundBuilder($files),
            self::Image => new ImageBuilder($files),
            self::Text => new TextBuilder(),
            self::Line => new LineBuilder(),
            self::Key => new KeyBuilder(),
            self::EndKey => new EndKeyBuilder($messages),
        };
    }
}
