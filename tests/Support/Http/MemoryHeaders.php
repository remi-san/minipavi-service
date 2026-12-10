<?php

declare(strict_types=1);

namespace MiniPaviService\Tests\Support\Http;

use MiniPaviService\Http\HeaderSender;

/**
 * Header sender keeping the status and the headers, to check what was sent: PHP's command line
 * keeps no header (headers_list() is empty there)
 */
final class MemoryHeaders implements HeaderSender
{
    /** @var list<string> each thing sent: "status <code>", or a line "name: value" after "replace" or "add" */
    public array $sent = [];

    /**
     * @param ?string $outputStartedAt where output started, as it says it (outputStartedAt());
     *                                 null: it didn't
     */
    public function __construct(
        private ?string $outputStartedAt = null,
    ) {}

    public function outputStartedAt(): ?string
    {
        return $this->outputStartedAt;
    }

    public function status(int $code): void
    {
        $this->sent[] = "status {$code}";
    }

    public function replace(string $name, string $value): void
    {
        $this->sent[] = "replace {$name}: {$value}";
    }

    public function add(string $name, string $value): void
    {
        $this->sent[] = "add {$name}: {$value}";
    }
}
