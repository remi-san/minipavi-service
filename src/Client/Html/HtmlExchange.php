<?php

declare(strict_types=1);

namespace MiniPaviService\Client\Html;

use MiniPaviService\Client\ClientExchange;
use MiniPaviService\Gateway\GatewayRequest;
use MiniPaviService\Gateway\GatewayResponse;
use MiniPaviService\Gateway\Responder;
use Nyholm\Psr7\Response;
use Psr\Http\Message\ResponseInterface;

/**
 * A request of HtmlClient's page, responded to with the next page: the response's screen drawn
 * over the screen the page showed, its input fields and the function keys. A response calling
 * this service (ServiceCallCommand) calls it at once, as the gateway does, the next page showing
 * both responses; one calling another service shows the page as it was, with
 * FrameworkMessage::WebLeave on line 0
 */
final readonly class HtmlExchange implements ClientExchange
{
    /**
     * @param GatewayRequest $request what the page posted: the key, the lines typed, the context
     * @param HtmlPageState $page what the page showed (nothing for its first request)
     * @param string $serviceUrl URL of the service: the page's title, and where it stays
     * @param HtmlForm $form the page's, drawing the next one
     */
    public function __construct(
        private GatewayRequest $request,
        private HtmlPageState $page,
        private string $serviceUrl,
        private HtmlForm $form,
    ) {}

    /**
     * What the page posted, without the page itself
     */
    public function request(): GatewayRequest
    {
        return $this->request;
    }

    /**
     * The next page (HtmlCommandRenderer): the response's screen drawn over the one the page
     * showed, its input fields and the keys; for a response calling this service, the service
     * called at once with service (HtmlServiceCalls); for one calling another service, the page
     * as it was, with FrameworkMessage::WebLeave on line 0
     */
    public function respond(GatewayResponse $response, Responder $service): ResponseInterface
    {
        $html = (new HtmlCommandRenderer(
            $this->form,
            new HtmlServiceCalls($service, $this->request),
            $response,
            $this->page,
            $this->serviceUrl,
        ))->html();

        return new Response(200, ['Content-Type' => 'text/html; charset=utf-8'], $html);
    }
}
