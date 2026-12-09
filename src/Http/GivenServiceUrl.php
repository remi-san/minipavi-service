<?php

declare(strict_types=1);

namespace MiniPaviService\Http;

use MiniPaviService\Http\Url\Origin;
use MiniPaviService\Http\Url\ServiceUrl;
use Psr\Log\LoggerInterface;

/**
 * The service's URL given (KernelBuilder::withServiceUrl())
 *
 * @internal
 */
final readonly class GivenServiceUrl implements ServiceUrlSource
{
    public function __construct(
        private ServiceUrl $serviceUrl,
    ) {}

    /**
     * The URL given
     */
    public function origin(LoggerInterface $logger): Origin
    {
        return $this->serviceUrl;
    }
}
