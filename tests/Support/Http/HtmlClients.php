<?php

declare(strict_types=1);

namespace MiniPaviService\Tests\Support\Http;

use MiniPaviService\Client\Html\HtmlClient;
use MiniPaviService\Client\Html\HtmlForm;
use MiniPaviService\Client\Html\HtmlRenderer;
use MiniPaviService\Gateway\Command\CallMode;
use MiniPaviService\Gateway\Command\ServiceCallCommand;
use MiniPaviService\Gateway\GatewayResponse;
use MiniPaviService\Gateway\Responder;
use MiniPaviService\Message\Messages;
use MiniPaviService\Message\MessagesXmlParser;

/**
 * The HTML view of a service, as the HtmlClient tests drive it: its client, and the page it
 * gives for a response
 */
final class HtmlClients
{
    public const SERVICE_URL = 'http://services/Svc/index.php';

    public static function client(?Messages $messages = null): HtmlClient
    {
        $messages ??= (new MessagesXmlParser())->defaults();

        return new HtmlClient(new HtmlForm(new HtmlRenderer(), $messages));
    }

    /**
     * Page the client gives for a response, to a form posted with values: the request is read
     * by the client, with its state, as ServiceRunner does
     *
     * @param array<string, mixed> $form
     * @param Responder $service called again by a call to the service at once
     */
    public static function page(
        GatewayResponse $response,
        array $form = [],
        ?Messages $messages = null,
        Responder $service = new QueuedResponder(),
    ): string {
        $exchange = self::client($messages)
            ->exchange(HttpRequests::posting('Mozilla/5.0', [], $form), self::SERVICE_URL);

        return (string) $exchange->respond($response, $service)->getBody();
    }

    /**
     * A command calling another service, which the HTML view blocks
     */
    public static function leaving(): ServiceCallCommand
    {
        return new ServiceCallCommand('https://example.org/', CallMode::Connect);
    }
}
