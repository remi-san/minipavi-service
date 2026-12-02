<?php

declare(strict_types=1);

namespace MiniPaviService\Controller\Pagination;

use MiniPaviService\Controller\ControllerState;
use MiniPaviService\Controller\Request;
use MiniPaviService\Controller\Response;

/**
 * What the keys other than Suite, Retour and Répétition do on a PaginatedController's page
 * (e.g. Envoi, Sommaire); StayOnPage when they do nothing
 */
interface OtherKeys
{
    /**
     * Response to a key other than Suite, Retour and Répétition, on the page shown: stay on
     * it, turn it, or any other response
     *
     * @param Request<ControllerState, PageParameters> $request
     *
     * @return Response<ControllerState>
     */
    public function respond(Request $request, ShownPage $page): Response;
}
