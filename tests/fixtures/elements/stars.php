<?php

declare(strict_types=1);

// The elements of a service: the framework's, but <image>, and its own (StarsElements)

use MiniPaviService\Page\Parser\ElementSets;
use MiniPaviService\Page\Parser\StandardElement;
use MiniPaviService\Page\Parser\StandardElements;
use MiniPaviService\Tests\Support\Page\StarsElements;

return new ElementSets((new StandardElements())->without(StandardElement::Image), new StarsElements());
