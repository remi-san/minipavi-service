<?php

declare(strict_types=1);

namespace MiniPaviService\Tests\Client\Html\HtmlClient;

use MiniPaviService\Client\Html\HtmlClient;
use MiniPaviService\Client\Html\HtmlCommandRenderer;
use MiniPaviService\Client\Html\HtmlExchange;
use MiniPaviService\Client\Html\HtmlField;
use MiniPaviService\Client\Html\HtmlForm;
use MiniPaviService\Client\Html\HtmlPageState;
use MiniPaviService\Client\Html\PostedForm;
use MiniPaviService\Gateway\Command\CallMode;
use MiniPaviService\Gateway\Command\FormCommand;
use MiniPaviService\Gateway\Command\InputCommand;
use MiniPaviService\Gateway\Command\ServiceCallCommand;
use MiniPaviService\Gateway\GatewayResponse;
use MiniPaviService\Message\FrameworkMessage;
use MiniPaviService\Message\MessagesXmlParser;
use MiniPaviService\Minitel\FormField;
use MiniPaviService\Minitel\FunctionKey;
use MiniPaviService\Minitel\InputField;
use MiniPaviService\Minitel\InputForm;
use MiniPaviService\Minitel\InputValues;
use MiniPaviService\Minitel\Position;
use MiniPaviService\Minitel\Span;
use MiniPaviService\Tests\Support\Http\BrowserPages;
use MiniPaviService\Tests\Support\Http\HtmlClients;
use MiniPaviService\Tests\Support\Http\HttpRequests;
use MiniPaviService\Tests\Support\Http\QueuedResponder;
use MiniPaviService\Vdt\Vdt;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Leaving the service, which the HTML view blocks: the page the user was on is shown again,
 * with what they typed
 */
#[CoversClass(HtmlClient::class)]
#[CoversClass(HtmlCommandRenderer::class)]
#[CoversClass(HtmlExchange::class)]
#[CoversClass(HtmlField::class)]
#[CoversClass(HtmlForm::class)]
#[CoversClass(HtmlPageState::class)]
#[CoversClass(PostedForm::class)]
final class HtmlClientLeavingTest extends TestCase
{
    public function testLeavingTheServiceIsBlocked(): void
    {
        // The page the key is pressed on: its hidden values, posted back as they are
        $before = Vdt::clearScreen()->append(Vdt::position(new Position(row: 3)), Vdt::text('Annuaire'));
        $page = HtmlClients::page(
            new GatewayResponse(
                $before,
                '{"route":"directory"}',
                command: new InputCommand(
                    new InputField(new Span(new Position(23, 7), 23), validWith: [FunctionKey::Send]),
                ),
            ),
        );
        $form = ['key' => 'ENVOI'] + BrowserPages::hiddenValues($page);

        // Without a context, as a call to another service is sent (CallMode::contextSent())
        $html = HtmlClients::page(new GatewayResponse(Vdt::line0('Cnx en cours'), '', HtmlClients::leaving()), $form);

        $shown = BrowserPages::shownText($html);
        self::assertStringContainsString('Annuaire', $shown);
        self::assertStringContainsString(
            (new MessagesXmlParser())->defaults()->get(FrameworkMessage::WebLeave),
            $shown,
        );
        self::assertStringNotContainsString('Cnx en cours', $shown);
        // Where the user was: their context and their input
        self::assertSame('{"route":"directory"}', BrowserPages::hiddenValues($html)['context'] ?? null);
        self::assertSame(
            [['value' => '', 'style' => BrowserPages::place(new Position(row: 23, col: 7), length: 23)]],
            BrowserPages::fields($html),
        );
        self::assertSame(['ENVOI'], BrowserPages::enabledKeys($html));
    }

    public function testCallingTheServiceIsntLeaving(): void
    {
        $html = HtmlClients::page(
            new GatewayResponse(
                Vdt::position(new Position(row: 1))->append(Vdt::text('Ici')),
                '{}',
                new ServiceCallCommand(HtmlClients::SERVICE_URL, CallMode::Direct),
            ),
        );

        self::assertStringContainsString('Ici', BrowserPages::shownText($html));
        self::assertStringNotContainsString(
            (new MessagesXmlParser())->defaults()->get(FrameworkMessage::WebLeave),
            BrowserPages::shownText($html),
        );
    }

    public function testFormIsShownAgainWhenLeavingIsBlocked(): void
    {
        $page = HtmlClients::page(new GatewayResponse(new Vdt(), '{}', command: new FormCommand(
            new InputForm([
                new FormField('name', new Span(new Position(6, 8), 15)),
                new FormField('city', new Span(new Position(8, 8), 20)),
            ]),
            InputValues::fields(['city' => 'Paris']),
        )));
        $form = ['key' => 'ENVOI', 'content' => ['Rémi', 'Lyon']] + BrowserPages::hiddenValues($page);

        $exchange = HtmlClients::client()->exchange(
            HttpRequests::posting('Mozilla/5.0', [], $form),
            HtmlClients::SERVICE_URL,
        );
        $html = (string) $exchange
            ->respond(new GatewayResponse(new Vdt(), '{}', HtmlClients::leaving()), new QueuedResponder())
            ->getBody();

        self::assertSame(['Rémi', 'Lyon'], $exchange->request()->content);
        // As the page showed it
        self::assertSame(BrowserPages::fields($page), BrowserPages::fields($html));
        self::assertSame(['SOMMAIRE', 'ENVOI'], BrowserPages::enabledKeys($html));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function inputsThatCantBeRead(): iterable
    {
        yield 'not JSON' => ['not an input'];
        yield 'without its fields' => ['{"validWith":["ENVOI"]}'];
        yield 'off the screen' => ['{"fields":[{"row":30,"col":1,"length":4}]}'];
    }

    #[DataProvider('inputsThatCantBeRead')]
    public function testInputPostedBackThatCantBeReadIsNone(string $input): void
    {
        $form = ['key' => 'ENVOI', 'input' => $input];

        $exchange = HtmlClients::client()->exchange(
            HttpRequests::posting('Mozilla/5.0', [], $form),
            HtmlClients::SERVICE_URL,
        );

        // Shown again when leaving the service is blocked: no field
        $html = (string) $exchange
            ->respond(new GatewayResponse(new Vdt(), '{}', HtmlClients::leaving()), new QueuedResponder())
            ->getBody();
        self::assertSame([], BrowserPages::fields($html));
    }
}
