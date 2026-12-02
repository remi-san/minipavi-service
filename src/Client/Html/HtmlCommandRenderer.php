<?php

declare(strict_types=1);

namespace MiniPaviService\Client\Html;

use MiniPaviService\Gateway\Command\CommandSender;
use MiniPaviService\Gateway\Command\FormCommand;
use MiniPaviService\Gateway\Command\InputCommand;
use MiniPaviService\Gateway\Command\ServiceCallCommand;
use MiniPaviService\Gateway\Command\WaitForKeyCommand;
use MiniPaviService\Gateway\GatewayResponse;
use MiniPaviService\Message\FrameworkMessage;
use MiniPaviService\Message\Messages;
use MiniPaviService\Vdt\Vdt;

/**
 * Renders a response as HtmlClient's next page (HtmlExchange), sending its command as what
 * the page shows. The response's screen is drawn over the one the page showed, with the
 * fields of an input field or a form (HtmlInput); a call to another service is blocked, the
 * page shown as it was, with FrameworkMessage::WebLeave on line 0. A call to this service
 * isn't made at once, as the gateway makes it: the page waits for a key.
 *
 * @implements CommandSender<string>
 *
 * @internal
 */
final readonly class HtmlCommandRenderer implements CommandSender
{
    /**
     * @param HtmlPageState $page what the page showed
     * @param string $context the context the page posted: kept when the response is blocked
     * @param string $serviceUrl URL of the service: the page's title, and where it stays
     */
    public function __construct(
        private GatewayResponse $response,
        private HtmlPageState $page,
        private string $context,
        private string $serviceUrl,
        private HtmlForm $form,
        private Messages $messages,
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

        return $this->form->render(
            $this->page->screen->append(Vdt::line0($this->messages->get(FrameworkMessage::WebLeave))),
            $this->context,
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
