<?php

declare(strict_types=1);

namespace MiniPaviService\Tests\Support\Http;

use MiniPaviService\Http\HeaderSender;

/**
 * Header sender keeping the headers, to check what was sent: PHP's command line keeps none
 * (headers_list() is empty there)
 */
final class MemoryHeaders implements HeaderSender
{
    /** @var list<string> each line sent, "name: value", after "replace" or "add" */
    public array $sent = [];

    public function replace(string $name, string $value): void
    {
        $this->sent[] = "replace {$name}: {$value}";
    }

    public function add(string $name, string $value): void
    {
        $this->sent[] = "add {$name}: {$value}";
    }
}
