<?php

declare(strict_types=1);

namespace MiniPaviService\Tests\Support\Context;

use MiniPaviService\Gateway\Command\SessionContexts;

/**
 * The contexts a response can send, given as they are, to see which one a command picks
 */
final readonly class GivenContexts implements SessionContexts
{
    public function __construct(
        private string $session,
        private string $newSession,
    ) {}

    public function session(): string
    {
        return $this->session;
    }

    public function newSession(): string
    {
        return $this->newSession;
    }
}
