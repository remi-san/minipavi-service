<?php

declare(strict_types=1);

namespace MiniPaviService\Client\Html;

use MiniPaviService\Gateway\RefusedRequestException;

/**
 * Signs what HtmlForm's page posts back that the browser mustn't change (its input, the lines
 * kept without one), and checks it when it is posted back: the browser may post anything, and
 * the lines a controller gets are held to that input (HtmlInput::typed()). PageSeal signs it
 * with it for the page's context; Http\ContextPageSigner signs it with the service's context
 * signer.
 */
interface PageSigner
{
    /**
     * The value, with what verify() checks
     */
    public function sign(string $value): string;

    /**
     * The value signed by sign()
     *
     * @throws RefusedRequestException if sign() didn't give it, or it is past its lifetime
     */
    public function verify(string $signed): string;
}
