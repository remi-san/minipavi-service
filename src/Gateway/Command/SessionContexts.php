<?php

declare(strict_types=1);

namespace MiniPaviService\Gateway\Command;

/**
 * The contexts a response can send to the gateway, serialized and signed, of which its command
 * picks one (Command::contextSent()): the session's, or a new session's. Each is built only
 * when asked.
 */
interface SessionContexts
{
    /**
     * The context of this session, all of it: read back by this service with the next request
     * of the session
     */
    public function session(): string;

    /**
     * The context of a new session: at the default route, keeping nothing of this one. Not
     * empty, as the gateway keeps the context it had when a response gives none (MiniPavi
     * 1.6.1, MiniPavi::processResponseFromService()), and still valid for this service, should
     * it read it back
     */
    public function newSession(): string;
}
