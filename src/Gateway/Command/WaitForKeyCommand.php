<?php

declare(strict_types=1);

namespace MiniPaviService\Gateway\Command;

/**
 * Command waiting for the user's next key, then calling this service with it: what the gateway
 * does when a response asks for nothing else (DisplayPage)
 */
final readonly class WaitForKeyCommand implements Command
{
    public function sendWith(CommandSender $sender): mixed
    {
        return $sender->waitForKey($this);
    }

    /**
     * The session's: this service is called back with the key, in this session
     */
    public function contextSent(SessionContexts $contexts): string
    {
        return $contexts->session();
    }
}
