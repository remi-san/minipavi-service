<?php

declare(strict_types=1);

namespace MiniPaviService\Client\Html;

use MiniPaviService\Client\Client;
use MiniPaviService\Gateway\GatewayRequest;
use MiniPaviService\Gateway\RefusedRequestException;
use MiniPaviService\Minitel\ConnectionCode;
use Psr\Http\Message\ServerRequestInterface;

/**
 * Client of a browser instead of the gateway: shows the service's screen as an HTML form
 * posting back to its URL (HtmlForm), to navigate it as on a Minitel. A call to the service at
 * once is made at once, as the gateway makes it (HtmlServiceCalls); a key leaving the service is
 * blocked, with FrameworkMessage::WebLeave on line 0.
 *
 * The first request (no key posted) is a connection, as the gateway's: at the default route.
 */
final readonly class HtmlClient implements Client
{
    /**
     * @param HtmlForm $form the page's
     */
    public function __construct(
        private HtmlForm $form,
    ) {}

    /**
     * The key posted, with the lines typed in the last input and the context of the last
     * response that had one (HtmlPageState), and the page they were posted from; without a
     * key, a connection
     *
     * @throws RefusedRequestException for a page posted back that HtmlForm doesn't read
     *                                 (HtmlForm::read(): e.g. too big, or its input not the
     *                                 one signed): logged as a warning (ServiceRunner,
     *                                 Service::refused())
     */
    public function exchange(ServerRequestInterface $request, string $serviceUrl): HtmlExchange
    {
        $posted = $this->form->read($request);
        if ($posted === null) {
            return $this->blankPage(new GatewayRequest(ConnectionCode::Connect), $serviceUrl);
        }

        return new HtmlExchange(
            new GatewayRequest($posted->key, $posted->page->lines, $posted->page->context),
            $posted->page,
            $serviceUrl,
            $this->form,
        );
    }

    /**
     * No page yet: an empty screen, no input
     */
    public function unreadable(string $serviceUrl): HtmlExchange
    {
        return $this->blankPage(new GatewayRequest(null), $serviceUrl);
    }

    /**
     * The exchange of a request without a page posted (the first one, or one that couldn't be
     * read): an empty screen, no input
     */
    private function blankPage(GatewayRequest $request, string $serviceUrl): HtmlExchange
    {
        return new HtmlExchange($request, new HtmlPageState(), $serviceUrl, $this->form);
    }
}
