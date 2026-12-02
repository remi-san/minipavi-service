<?php

declare(strict_types=1);

namespace MiniPaviService\Page\Parser;

/**
 * A display element of the framework (StandardElements), by its tag
 */
enum StandardElement: string
{
    case Background = 'background';
    case Image = 'image';
    case Text = 'text';
    case Line = 'line';
    case Key = 'key';
    case EndKey = 'endkey';
}
