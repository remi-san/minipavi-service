<?php

declare(strict_types=1);

namespace MiniPaviService\Gateway\Command;

/**
 * What the gateway does after showing a response's content, besides waiting for a key: read an
 * input field (InputCommand), call a service (ServiceCallCommand)... Each client sends it its
 * own way, through its CommandSender: a command calls the sender's method for it.
 */
interface Command
{
    /**
     * Sends this command with the sender's method for it
     *
     * @template T
     *
     * @param CommandSender<T> $sender
     *
     * @return T
     */
    public function sendWith(CommandSender $sender): mixed;

    /**
     * The context sent to the gateway with this command, of the response's (contexts): the
     * session's when the gateway calls this service back in this session, which reads it; a new
     * session's, carrying nothing of this one, when it calls a service as a new connection,
     * which mustn't read it
     */
    public function contextSent(SessionContexts $contexts): string;
}
