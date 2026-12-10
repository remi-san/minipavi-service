<?php

declare(strict_types=1);

namespace MiniPaviService\Http;

use MiniPaviService\Core\Context\ContextSerializer;
use MiniPaviService\Core\Service;

/**
 * The Service as KernelBuilder wires it, and the ContextSerializer inside it, which reads the
 * context of its responses back (KernelBuilder::buildService()): to run it without HTTP, e.g.
 * in ServiceTester
 */
final readonly class WiredService
{
    public function __construct(
        public Service $service,
        public ContextSerializer $serializer,
    ) {}
}
