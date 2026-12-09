<?php

declare(strict_types=1);

namespace MiniPaviService\Http;

use MiniPaviService\Http\Url\Origin;
use MiniPaviService\Http\Url\RequestOrigin;
use Psr\Log\LoggerInterface;

/**
 * The service's URL taken from the request (KernelBuilder::withServiceUrlFromRequest()): a
 * client can set its host
 *
 * @internal
 */
final readonly class ServiceUrlFromRequest implements ServiceUrlSource
{
    public function __construct(
        private RequestOrigin $requestOrigin,
    ) {}

    /**
     * The request's origin, logging a warning
     */
    public function origin(LoggerInterface $logger): Origin
    {
        $logger->warning(
            "The service's URL is taken from the request's Host header, which a client can forge: set SERVICE_URL",
        );

        return $this->requestOrigin;
    }
}
