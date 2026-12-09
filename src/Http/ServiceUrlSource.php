<?php

declare(strict_types=1);

namespace MiniPaviService\Http;

use MiniPaviService\Http\Url\Origin;
use Psr\Log\LoggerInterface;

/**
 * Where the service chose its URL to come from (KernelBuilder): the URL given
 * (GivenServiceUrl), or the request (ServiceUrlFromRequest)
 *
 * @internal
 */
interface ServiceUrlSource
{
    /**
     * The origin of the service's URLs as chosen, logging what the service should know of it
     */
    public function origin(LoggerInterface $logger): Origin;
}
