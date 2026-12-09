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
 * the page showed, with its input's fields. A call to another service is blocked; one to this
 * service waits for a key.
 *
 * @implements CommandSender<string>
 *
 * @internal
 */
final readonly class HtmlCommandRenderer implements CommandSender
{
    /**
     * @param HtmlForm $form the page's, drawing the next one
     * @param HtmlPageState $page what the page showed, with its context: kept when the response
     *                            is blocked
     * @param string $serviceUrl URL of the service: the page's title, and where it stays
     */
    public function __construct(
        private HtmlForm $form,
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
     * This service again: the response, as when waiting for a key (the page doesn't call it
     * by itself, at once, unlike the gateway: the next key posted does); another one: blocked,
     * the user stays where they were
     */
    public function callService(ServiceCallCommand $command): string
    {
        if ($command->url === $this->serviceUrl) {
            return $this->shown(input: null);
        }

        return $this->form->renderLeaving(
            $this->page->screen,
            $this->page->context,
            $this->page->input,
            $this->serviceUrl,
        );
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
