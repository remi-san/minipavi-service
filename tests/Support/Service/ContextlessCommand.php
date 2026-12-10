<?php

declare(strict_types=1);

namespace MiniPaviService\Tests\Support\Service;

use MiniPaviService\Gateway\Command\Command;
use MiniPaviService\Gateway\Command\CommandSender;
use MiniPaviService\Gateway\Command\SessionContexts;
use MiniPaviService\Gateway\Command\WaitForKeyCommand;

/**
 * A service's own command, waiting for a key, that sends no context (an empty one): the
 * gateway then keeps the one it had
 */
final readonly class ContextlessCommand implements Command
{
    public function sendWith(CommandSender $sender): mixed
    {
        return $sender->waitForKey(new WaitForKeyCommand());
    }

    public function contextSent(SessionContexts $contexts): string
    {
        return '';
    }
}
