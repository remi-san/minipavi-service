<?php

declare(strict_types=1);

namespace MiniPaviService\Controller\Pagination;

use MiniPaviService\Controller\Request;
use MiniPaviService\Controller\Response;

/**
 * Other keys of a list that only turns its pages: they stay on the page shown, reading the
 * next input on it
 */
final readonly class StayOnPage implements OtherKeys
{
    public function respond(Request $request, ShownPage $page): Response
    {
        return $page->stay();
    }
}
