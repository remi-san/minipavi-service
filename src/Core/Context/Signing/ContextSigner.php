<?php

declare(strict_types=1);

namespace MiniPaviService\Core\Context\Signing;

/**
 * Signs the context sent to the gateway, and checks the one given back (ContextSerializer),
 * so that a context the service didn't send (e.g. POSTed by anyone, with another route or
 * other parameters) isn't restored: HmacContextSigner, or UnsignedContext not to sign it.
 *
 * Signing stops the context from being changed, not from being sent again, nor read: a
 * context the service signed can be replayed (from another session, or by a user going back
 * to an older context of their own; HmacContextSigner bounds it to the context's lifetime),
 * and its routes, states and parameters read. It is for
 * navigation state only: what a user mustn't undo or see (authentication, payment, quotas)
 * belongs in the service's own storage.
 */
interface ContextSigner
{
    /**
     * The context, with what verify() checks
     */
    public function sign(string $context): string;

    /**
     * The context signed by sign()
     *
     * @throws ForgedContextException if sign() didn't give it
     * @throws ExpiredContextException if it is past its lifetime, for a signer giving one
     */
    public function verify(string $signed): string;
}
