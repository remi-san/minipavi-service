<?php

declare(strict_types=1);

namespace MiniPaviService\Testing;

use Psr\Log\AbstractLogger;
use Psr\Log\LogLevel;

/**
 * Logger of the service under test (KernelBuilder::wiredService()), recording the errors it
 * logs (at error and above), for ServiceTester to report them: Service logs the exception of a
 * failed request, and responds with an error the test would only see on the screen. What is
 * logged below error (connections, warnings) isn't recorded
 */
final class ErrorRecorder extends AbstractLogger
{
    // The levels of an error: the request failed
    private const ERROR_LEVELS = [LogLevel::ERROR, LogLevel::CRITICAL, LogLevel::ALERT, LogLevel::EMERGENCY];

    /** @var list<\Throwable> errors logged since the last takeErrors() */
    private array $errors = [];

    /**
     * Records an error: the exception of its context (PSR-3's "exception"), or, without one, an
     * exception with its message
     *
     * @param array<mixed> $context
     */
    public function log($level, string|\Stringable $message, array $context = []): void
    {
        if (!in_array($level, self::ERROR_LEVELS, strict: true)) {
            return;
        }
        $exception = $context['exception'] ?? null;
        $this->errors[] = $exception instanceof \Throwable
            ? $exception
            : new \RuntimeException("Logged without an exception: {$message}");
    }

    /**
     * The errors logged since the last call, in their order, forgotten here
     *
     * @return list<\Throwable>
     */
    public function takeErrors(): array
    {
        $errors = $this->errors;
        $this->errors = [];

        return $errors;
    }
}
