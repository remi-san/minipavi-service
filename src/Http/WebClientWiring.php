<?php

declare(strict_types=1);

namespace MiniPaviService\Http;

use MiniPaviService\Client\Html\HtmlClient;
use MiniPaviService\Client\Html\HtmlForm;
use MiniPaviService\Client\Html\HtmlRenderer;
use MiniPaviService\Core\Context\Signing\ContextSigner;
use MiniPaviService\Message\Messages;

/**
 * The browsers' client (HtmlClient), its pages showing the service's messages, and signed with
 * the service's context signer (ContextPageSigner), so that the browser can't change their
 * input
 *
 * @internal
 */
final readonly class WebClientWiring implements ClientWiring
{
    /**
     * @param Messages $messages the service's, for the HTML client's texts
     */
    public function __construct(
        private Messages $messages,
    ) {}

    public function client(ContextSigner $signer): HtmlClient
    {
        return new HtmlClient(new HtmlForm(new HtmlRenderer(), new ContextPageSigner($signer), $this->messages));
    }
}
