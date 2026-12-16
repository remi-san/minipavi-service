<?php

declare(strict_types=1);

namespace MiniPaviService\Tests\Support\Http;

use MiniPaviService\Client\Html\HtmlClient;
use MiniPaviService\Client\Html\HtmlForm;
use MiniPaviService\Client\Html\HtmlInputJson;
use MiniPaviService\Client\Html\HtmlRenderer;
use MiniPaviService\Client\Html\PageSigner;
use MiniPaviService\Core\Context\Signing\HmacContextSigner;
use MiniPaviService\Core\Context\Signing\SystemClock;
use MiniPaviService\Gateway\Command\CallMode;
use MiniPaviService\Gateway\Command\ServiceCallCommand;
use MiniPaviService\Gateway\GatewayResponse;
use MiniPaviService\Gateway\Responder;
use MiniPaviService\Http\ContextPageSigner;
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

        return new HtmlClient(new HtmlForm(new HtmlRenderer(), self::signer(), $messages));
    }

    /**
     * What signs the pages of client(), with a key, as a service's
     */
    public static function signer(): PageSigner
    {
        return new ContextPageSigner(new HmacContextSigner(new SystemClock(), 'secret'));
    }

    /**
     * The values a page posts back signed (by signer()), as HtmlForm writes them: its input's
     * JSON ('' for none: HtmlInputJson::encode()), and the lines kept without an input
     *
     * @param list<string> $lines
     *
     * @return array{input: string, lines: string}
     */
    public static function signed(string $input = '', array $lines = []): array
    {
        return [
            'input' => self::signer()->sign($input),
            'lines' => self::signer()->sign((new HtmlInputJson())->encodeLines($lines)),
        ];
    }

    /**
     * Page the client gives for a response, to a form posted with values: the request is read
     * by the client, with its state, as ServiceRunner does. A form without its signed values
     * is posted with those of a page without input nor lines kept (signed())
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
            ->exchange(HttpRequests::posting('Mozilla/5.0', [], $form + self::signed()), self::SERVICE_URL);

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
