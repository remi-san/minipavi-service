<?php

declare(strict_types=1);

namespace MiniPaviService\Client\Html;

use MiniPaviService\Gateway\Command\CommandSender;
use MiniPaviService\Gateway\Command\FormCommand;
use MiniPaviService\Gateway\Command\InputCommand;
use MiniPaviService\Gateway\Command\ServiceCallCommand;
use MiniPaviService\Gateway\Command\WaitForKeyCommand;
use MiniPaviService\Gateway\GatewayResponse;

/**
 * Renders a response as HtmlClient's next page (HtmlExchange): its screen drawn over the one
 * the page showed, with its input's fields. A call to this service runs at once, as the gateway
 * does it, the page showing its response; one to another service is blocked.
 *
 * @implements CommandSender<string>
 *
 * @internal
 */
final readonly class HtmlCommandRenderer implements CommandSender
{
    /**
     * @param HtmlForm $form the page's, drawing the next one
     * @param HtmlServiceCalls $calls the calls to the service at once, as the gateway makes
     *                                them
     * @param GatewayResponse $response the response to render
     * @param HtmlPageState $page the page it is drawn over, restored when it is blocked
     * @param string $serviceUrl URL of the service: the page's title, and where it stays
     */
    public function __construct(
        private HtmlForm $form,
        private HtmlServiceCalls $calls,
        private GatewayResponse $response,
        private HtmlPageState $page,
        private string $serviceUrl,
    ) {}

    /**
     * The next page
     */
    public function html(): string
    {
        return $this->response->command->sendWith($this);
    }

    /**
     * The response, without a field
     */
    public function waitForKey(WaitForKeyCommand $command): string
    {
        return $this->shown(input: null);
    }

    /**
     * The response, with the field
     */
    public function readInput(InputCommand $command): string
    {
        return $this->shown(HtmlInput::ofField($command));
    }

    /**
     * The response, with the form's fields
     */
    public function readForm(FormCommand $command): string
    {
        return $this->shown(HtmlInput::ofForm($command));
    }

    /**
     * This service again: called at once, as the gateway does (HtmlServiceCalls), the page
     * showing its response over this one; past the gateway's limit of calls in a row, this
     * response, as when waiting for a key. Another one: blocked, the user stays where they
     * were
     */
    public function callService(ServiceCallCommand $command): string
    {
        if ($command->url !== $this->serviceUrl) {
            return $this->form->renderLeaving(
                $this->page->screen,
                $this->page->context,
                $this->page->input,
                $this->serviceUrl,
            );
        }
        $response = $this->calls->call($command->mode, $this->response->context);
        if ($response === null) {
            return $this->shown(input: null);
        }
        $page = new HtmlPageState($this->page->screen->append($this->response->vdt), context: $this->response->context);

        return (new self($this->form, $this->calls, $response, $page, $this->serviceUrl))->html();
    }

    /**
     * The response's screen over the page's, with its input, if any
     */
    private function shown(?HtmlInput $input): string
    {
        return $this->form->render(
            $this->page->screen->append($this->response->vdt),
            $this->response->context,
            $input,
            $this->serviceUrl,
        );
    }
}
