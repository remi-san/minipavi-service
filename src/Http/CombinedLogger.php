<?php

declare(strict_types=1);

namespace MiniPaviService\Http;

use Psr\Log\AbstractLogger;
use Psr\Log\LoggerInterface;

/**
 * Logs each record to two loggers, in their order: the builder's, and the one ServiceTester
 * records the service's errors with (KernelBuilder::wiredService())
 */
final class CombinedLogger extends AbstractLogger
{
    public function __construct(
        private readonly LoggerInterface $first,
        private readonly LoggerInterface $second,
    ) {}

    /**
     * Logs the record to both loggers
     *
     * @param array<mixed> $context
     */
    public function log($level, string|\Stringable $message, array $context = []): void
    {
        $this->first->log($level, $message, $context);
        $this->second->log($level, $message, $context);
    }
}
