<?php

declare(strict_types=1);

namespace MiniPaviService\Gateway\Command;

use MiniPaviService\Minitel\ConnectionCode;

/**
 * How the gateway calls another service, right away (ServiceCallCommand)
 */
enum CallMode: string
{
    // As a new connection: the service is called with fctn DIRECTCNX
    case Connect = 'yes-cnx';
    // As the continuation of the session: the service is called with fctn DIRECT
    case Direct = 'yes';

    /**
     * The context sent to the gateway with a call in this mode, of the response's (contexts):
     * a new session's for a new connection, carrying nothing of this one, as the service
     * called mustn't read it (another one, and a new session anyway); the session's for the
     * continuation of the session, read back with the next request (DIRECT)
     */
    public function contextSent(SessionContexts $contexts): string
    {
        return match ($this) {
            self::Connect => $contexts->newSession(),
            self::Direct => $contexts->session(),
        };
    }

    /**
     * The key of the request the gateway calls the service with in this mode:
     * ConnectionCode::DirectConnect (DIRECTCNX) for a new connection; for the continuation of
     * the session, DIRECT, which is no Key (GatewayRequest::keyOf()): null
     */
    public function key(): ?ConnectionCode
    {
        return match ($this) {
            self::Connect => ConnectionCode::DirectConnect,
            self::Direct => null,
        };
    }
}
