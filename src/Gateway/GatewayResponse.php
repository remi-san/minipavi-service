<?php

declare(strict_types=1);

namespace MiniPaviService\Gateway;

use MiniPaviService\Gateway\Command\Command;
use MiniPaviService\Gateway\Command\WaitForKeyCommand;
use MiniPaviService\InvalidValueException;
use MiniPaviService\Vdt\Vdt;

/**
 * Response to a request of the MiniPavi gateway: the Videotex content to show, the context to
 * give back with the next request, and what the gateway does next
 */
final readonly class GatewayResponse
{
    /**
     * The characters of the context the gateway gives back: it keeps 64,000 of them and cuts the
     * rest (MiniPavi 1.6.1, MiniPavi::processResponseFromService(), under MiniPaviCli::send()'s
     * 65,000), and the next request's context couldn't be read (its signature wouldn't match, or
     * its JSON would be cut)
     */
    public const MAX_CONTEXT_LENGTH = 64_000;

    /**
     * @param Vdt $vdt Videotex content, stringified by MiniPaviCliGateway only
     * @param string $context serialized and signed context (ContextSerializer::serialize()),
     *                        given back with the next request; 64,000 characters at most
     * @param Command $command what the gateway does next (e.g. reading an input field,
     *                         Page::inputCommand()); by default, waits for a key, then calls
     *                         this service
     *
     * @throws InvalidValueException for a context longer than the gateway gives back
     */
    public function __construct(
        public Vdt $vdt,
        public string $context,
        public Command $command = new WaitForKeyCommand(),
    ) {
        $length = mb_strlen($context);
        if ($length > self::MAX_CONTEXT_LENGTH) {
            throw new InvalidValueException(\sprintf(
                'The context is %d characters long, more than the %d the gateway gives back: keep less in the controllers\' parameters',
                $length,
                self::MAX_CONTEXT_LENGTH,
            ));
        }
    }

    /**
     * The context the gateway keeps after this response, and sends with the next request: this
     * response's, or, when it is empty, the one it kept before (MiniPavi 1.6.1,
     * MiniPavi::processResponseFromService())
     *
     * @param string $kept the context the gateway kept before this response
     */
    public function contextKept(string $kept): string
    {
        return $this->context === '' ? $kept : $this->context;
    }
}
