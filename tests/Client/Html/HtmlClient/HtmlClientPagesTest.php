<?php

declare(strict_types=1);

namespace MiniPaviService\Tests\Client\Html\HtmlClient;

use MiniPaviService\Client\Html\HtmlClient;
use MiniPaviService\Client\Html\HtmlCommandRenderer;
use MiniPaviService\Client\Html\HtmlExchange;
use MiniPaviService\Client\Html\HtmlForm;
use MiniPaviService\Client\Html\HtmlPageState;
use MiniPaviService\Client\Html\HtmlRenderer;
use MiniPaviService\Client\Html\PostedForm;
use MiniPaviService\Gateway\GatewayResponse;
use MiniPaviService\Message\MessagesXmlParser;
use MiniPaviService\Minitel\Position;
use MiniPaviService\Tests\Support\Http\BrowserPages;
use MiniPaviService\Tests\Support\Http\HtmlClients;
use MiniPaviService\Tests\Support\Http\HttpRequests;
use MiniPaviService\Tests\Support\Http\QueuedResponder;
use MiniPaviService\Vdt\Compactor;
use MiniPaviService\Vdt\Screen\Screen;
use MiniPaviService\Vdt\Vdt;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The page the HTML view gives the browser, as the browser reads it: an HTML response, its
 * title, the screen it shows and keeps for the next response, and the context it posts back
 */
#[CoversClass(HtmlClient::class)]
#[CoversClass(HtmlCommandRenderer::class)]
#[CoversClass(HtmlExchange::class)]
#[CoversClass(HtmlPageState::class)]
#[CoversClass(PostedForm::class)]
final class HtmlClientPagesTest extends TestCase
{
    public function testPageKeepsTheContextAndTheScreen(): void
    {
        $vdt = Vdt::clearScreen()->append(Vdt::position(new Position(row: 1)), Vdt::text('Bonjour <3'));
        $html = HtmlClients::page(new GatewayResponse($vdt, '{"route":"home"}'));

        // A standards mode page, posting its form back to the service
        self::assertStringStartsWith('<!doctype html>', $html);
        self::assertSame(['post'], BrowserPages::values($html, query: '//form/@method'));
        self::assertSame(HtmlClients::SERVICE_URL, BrowserPages::title($html));
        self::assertStringContainsString('Bonjour <3', BrowserPages::shownText($html));
        // The screen written again from what it shows; sealed to the context, no input, and no
        // line kept
        $hidden = BrowserPages::hiddenValues($html);
        $seal = HtmlClients::seal();
        self::assertSame([
            'context' => '{"route":"home"}',
            'input' => '',
            'screen' => base64_encode(
                (new Compactor())
                    ->compact($vdt)
                    ->toString(),
            ),
            'lines' => '{"lines":[]}',
        ], [
            ...$hidden,
            'input' => $seal->open($hidden['input'] ?? '', '{"route":"home"}'),
            'lines' => $seal->open($hidden['lines'] ?? '', '{"route":"home"}'),
        ]);
    }

    public function testPageIsAnHtmlResponse(): void
    {
        $response = HtmlClients::client()
            ->exchange(HttpRequests::to('Mozilla/5.0', []), HtmlClients::SERVICE_URL)
            ->respond(new GatewayResponse(new Vdt(), '{}'), new QueuedResponder());

        self::assertSame(200, $response->getStatusCode());
        self::assertSame(['text/html; charset=utf-8'], $response->getHeader('Content-Type'));
    }

    public function testPageLoadsTheMinitelFontFromItsOwnUrlNextToTheService(): void
    {
        $html = HtmlClients::page(new GatewayResponse(new Vdt(), ''));

        self::assertCount(1, BrowserPages::nodes($html, query: BrowserPages::screen()));
        // Not embedded: the browser keeps it from one page to the next
        self::assertStringContainsString(
            '@font-face { font-family: Minitel; src: url("http://services/Svc/fonts/Minitel.ttf") format("truetype"); }',
            BrowserPages::stylesheet($html),
        );
        self::assertStringNotContainsString('base64,', $html);
        // Its only other resource: no script, no stylesheet
        self::assertCount(0, BrowserPages::nodes($html, query: '//script | //link'));
    }

    public function testTitleOfThePageIsShownAsItIsGiven(): void
    {
        $messages = (new MessagesXmlParser())->defaults();
        $form = new HtmlForm(new HtmlRenderer(), HtmlClients::seal(), $messages);

        $html = $form->render(new HtmlPageState(), serviceUrl: 'http://example.org/<a & "b">/index.php');

        self::assertSame('http://example.org/<a & "b">/index.php', BrowserPages::title($html));
        // No markup injected
        self::assertCount(0, BrowserPages::nodes($html, query: '//title/* | //a'));
    }

    public function testResponseIsDrawnOverTheScreenSoFar(): void
    {
        $before = Vdt::clearScreen()->append(Vdt::position(new Position(row: 3)), Vdt::text('Page 2/2'));

        $html = HtmlClients::page(new GatewayResponse(Vdt::line0('Dernière page'), '{}'), [
            'key' => 'SUITE',
            'screen' => base64_encode($before->toString()),
        ]);

        self::assertStringContainsString('Page 2/2', BrowserPages::shownText($html));
        self::assertStringContainsString('Dernière page', BrowserPages::shownText($html));
    }

    public function testScreenPostedBackDoesntGrowWithTheKeysPressedWithoutAClearScreen(): void
    {
        // A page drawn once, then a field of the same width updated at each key, without
        // clearing the screen
        $page = Vdt::clearScreen()->append(Vdt::position(new Position(row: 3)), Vdt::text('Compteur'));
        $screen = '';
        $sizes = [];
        foreach (range(start: 1, end: 20) as $key) {
            $response = $key === 1
                ? $page
                : Vdt::position(new Position(row: 5))->append(Vdt::text(\sprintf('n° %02d', $key)));
            $html = HtmlClients::page(new GatewayResponse($response, '{}'), [
                'key' => 'SUITE',
                'screen' => $screen,
            ]);
            $screen = BrowserPages::hiddenValues($html)['screen'] ?? '';
            $sizes[] = \strlen((string) base64_decode($screen, strict: true));
        }

        // The same size from the second key on: what the screen shows, not what drew it
        self::assertSame(array_fill(start_index: 0, count: 19, value: $sizes[1]), \array_slice($sizes, offset: 1));
        self::assertSame(
            Screen::of($page->append(Vdt::position(new Position(row: 5)), Vdt::text('n° 20')))->text(),
            Screen::of(new Vdt((string) base64_decode($screen, strict: true)))->text(),
        );
    }

    public function testScreenIsKeptFromItsLastClear(): void
    {
        $before = Vdt::clearScreen()->append(Vdt::position(new Position(row: 3)), Vdt::text('Avant'));
        $response = Vdt::clearScreen()->append(Vdt::position(new Position(row: 3)), Vdt::text('Après'));

        $html = HtmlClients::page(new GatewayResponse($response, '{}'), [
            'key' => 'SUITE',
            'screen' => base64_encode($before->toString()),
        ]);

        $kept = (string) base64_decode(BrowserPages::hiddenValues($html)['screen'] ?? '', strict: true);
        // Screens are values: equal when each cell shows the same character, attributes and part
        self::assertEquals(Screen::of($response), Screen::of(new Vdt($kept)));
        self::assertStringNotContainsString('Avant', $kept);
        self::assertStringNotContainsString('Avant', BrowserPages::shownText($html));
    }
}
