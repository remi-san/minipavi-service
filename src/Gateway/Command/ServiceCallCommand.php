<?php

declare(strict_types=1);

namespace MiniPaviService\Gateway\Command;

/**
 * Command calling a service at once, without waiting for the user (RunCommand::connectTo()):
 * another service, as a new connection, with a new session's context; or this one as the
 * continuation of the session, with the session's (contextSent())
 */
final readonly class ServiceCallCommand implements Command
{
    /**
     * @param string $url URL of the service called
     * @param CallMode $mode as a new connection, or as the continuation of the session
     */
    public function __construct(
        public string $url,
        public CallMode $mode,
    ) {}

    public function sendWith(CommandSender $sender): mixed
    {
        return $sender->callService($this);
    }

    /**
     * The one its mode sends (CallMode::contextSent())
     */
    public function contextSent(SessionContexts $contexts): string
    {
        return $this->mode->contextSent($contexts);
    }
}
