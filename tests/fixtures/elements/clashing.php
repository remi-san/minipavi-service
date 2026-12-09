<?php

declare(strict_types=1);

// Elements of which two have the tag text: the framework's and a service's

use MiniPaviService\Page\Parser\ElementSets;
use MiniPaviService\Page\Parser\StandardElements;
use MiniPaviService\Tests\Support\Page\StarsElements;

return new ElementSets(new StandardElements(), new StarsElements('text'));
