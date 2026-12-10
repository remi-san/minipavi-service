<?php

declare(strict_types=1);

namespace MiniPaviService\Http;

use Psr\Log\AbstractLogger;
use Psr\Log\LoggerInterface;

/**
 * Logs each record to every logger given to KernelBuilder (withLogger()), in their order;
 * without any, it logs nowhere. Immutable: with() gives a copy logging to one more
 *
 * @internal
 */
final class CombinedLogger extends AbstractLogger
{
    /**
     * @param list<LoggerInterface> $loggers where each record is logged, in this order
     */
    private function __construct(
        private readonly array $loggers,
    ) {}

    /**
     * A logger logging nowhere, until given loggers (with())
     */
    public static function none(): self
    {
        return new self([]);
    }

    /**
     * This logger, logging to logger too, after the others
     */
    public function with(LoggerInterface $logger): self
    {
        return new self([...$this->loggers, $logger]);
    }

    /**
     * Logs the record to each logger
     *
     * @param array<mixed> $context
     */
    public function log($level, string|\Stringable $message, array $context = []): void
    {
        foreach ($this->loggers as $logger) {
            $logger->log($level, $message, $context);
        }
    }
}
