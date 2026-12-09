<?php

declare(strict_types=1);

namespace MiniPaviService\Http\Url;

use Psr\Http\Message\ServerRequestInterface;

/**
 * Where the scheme and host of the service's URLs (RequestUrl) come from: the service's URL
 * given (ServiceUrl, SERVICE_URL), or the request (RequestOrigin)
 */
interface Origin
{
    /**
     * scheme://host[:port] of the service's URLs, for this request
     */
    public function forRequest(ServerRequestInterface $request): string;
}
