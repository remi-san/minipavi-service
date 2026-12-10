<?php

declare(strict_types=1);

namespace MiniPaviService\Core\Context;

use MiniPaviService\Gateway\Command\SessionContexts;
use MiniPaviService\InvalidValueException;

/**
 * The contexts a response of the session can send, as the serializer writes them (signed):
 * the session's, or a new session's (ContextSerializer::serializeNewSession()), each
 * serialized only when its command picks it (Command::contextSent())
 *
 * @internal for RequestFlow
 */
final readonly class SerializedContexts implements SessionContexts
{
    /**
     * @param ContextSerializer $serializer writes the context picked, signing it
     * @param Context $context the session's context
     */
    public function __construct(
        private ContextSerializer $serializer,
        private Context $context,
    ) {}

    /**
     * @throws InvalidValueException if a parameter can't be JSON (e.g. text that isn't UTF-8)
     */
    public function session(): string
    {
        return $this->serializer->serialize($this->context);
    }

    public function newSession(): string
    {
        return $this->serializer->serializeNewSession();
    }
}
