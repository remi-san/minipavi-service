<?php

declare(strict_types=1);

namespace MiniPaviService\Tests\Client\Html\HtmlClient;

use MiniPaviService\Client\Html\HtmlClient;
use MiniPaviService\Client\Html\HtmlForm;
use MiniPaviService\Controller\Response\RunCommand;
use MiniPaviService\Core\Context\ContextSerializer;
use MiniPaviService\Core\Service;
use MiniPaviService\Core\Sessions;
use MiniPaviService\Gateway\Command\InputCommand;
use MiniPaviService\Gateway\GatewayRequest;
use MiniPaviService\Gateway\GatewayResponse;
use MiniPaviService\Gateway\RefusedRequestException;
use MiniPaviService\Http\ServiceRunner;
use MiniPaviService\Message\FrameworkMessage;
use MiniPaviService\Message\MessagesXmlParser;
use MiniPaviService\Minitel\FunctionKey;
use MiniPaviService\Minitel\InputField;
use MiniPaviService\Minitel\Position;
use MiniPaviService\Minitel\Span;
use MiniPaviService\Tests\Support\Http\BrowserPages;
use MiniPaviService\Tests\Support\Http\HtmlClients;
use MiniPaviService\Tests\Support\Http\HttpRequests;
use MiniPaviService\Tests\Support\Http\MemoryLogger;
use MiniPaviService\Tests\Support\Service\Routers;
use MiniPaviService\Vdt\Vdt;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LogLevel;

/**
 * The input the page posts back, and the lines it keeps without one, signed with the service's
 * context signer: what the browser posts is held to the input the service asked for, not to
 * one the browser changed
 */
#[CoversClass(HtmlClient::class)]
#[CoversClass(HtmlForm::class)]
final class HtmlClientSignedInputTest extends TestCase
{
    // The input of the issue: a field of 5 characters, validated with Envoi
    private const INPUT = '{"fields":[{"row":5,"col":1,"length":5}],"validWith":["ENVOI"]}';

    public function testTheInputSignedHoldsTheLines(): void
    {
        $page = self::pageWithAFieldOf5();

        $request = self::requestOf(['content' => [str_repeat('x', times: 200)]] + BrowserPages::posted($page, 'ENVOI'));

        self::assertSame(['xxxxx'], $request->content);
    }

    public function testAnInputChangedIsRefused(): void
    {
        $page = self::pageWithAFieldOf5();
        // Its signature kept, a longer field and another key
        $input = str_replace(
            ['"length":5', '"ENVOI"'],
            ['"length":200', '"SOMMAIRE"'],
            BrowserPages::hiddenValues($page)['input'] ?? '',
        );

        $this->expectException(RefusedRequestException::class);

        self::requestOf(['input' => $input, 'content' => [str_repeat('x', times: 200)]]
        + BrowserPages::posted($page, 'SOMMAIRE'));
    }

    public function testAnInputPostedUnsignedIsRefused(): void
    {
        $posted = ['input' => self::INPUT] + BrowserPages::posted(self::pageWithAFieldOf5(), 'ENVOI');

        $this->expectException(RefusedRequestException::class);

        self::requestOf($posted);
    }

    public function testAnInputSignedForAPageOfAnotherContextIsRefused(): void
    {
        // The context picks the route, so the controller reading the input: another page's
        // input would give it a key and lines it never asked for
        $other = HtmlClients::page(
            new GatewayResponse(
                new Vdt(),
                '{"route":"other"}',
                new InputCommand(new InputField(new Span(new Position(5, 1), 2), validWith: [FunctionKey::Guide])),
            ),
        );
        $posted =
            ['input' => BrowserPages::hiddenValues($other)['input'] ?? '']
            + BrowserPages::posted(self::pageWithAFieldOf5(), 'GUIDE');

        $this->expectException(RefusedRequestException::class);
        $this->expectExceptionMessage('Posted a value of the page signed for another context');

        self::requestOf(['content' => ['abcdef']] + $posted);
    }

    public function testTheInputAndLinesOfAPageWithoutInputOfAnotherContextAreRefused(): void
    {
        // No input: any key would be read
        $other = BrowserPages::hiddenValues(HtmlClients::page(new GatewayResponse(new Vdt(), '{"route":"other"}')));
        $posted =
            [
                'input' => $other['input'] ?? '',
                'lines' => $other['lines'] ?? '',
            ] + BrowserPages::posted(self::pageWithAFieldOf5(), 'SOMMAIRE');

        $this->expectException(RefusedRequestException::class);
        $this->expectExceptionMessage('Posted a value of the page signed for another context');

        self::requestOf($posted);
    }

    public function testLinesKeptOfAPageOfAnotherContextAreRefused(): void
    {
        $waiting = HtmlClients::page(new GatewayResponse(new Vdt(), '{}'), ['content' => ['abc']]
        + BrowserPages::posted(self::pageWithAFieldOf5(), 'ENVOI'));
        $other = BrowserPages::hiddenValues(HtmlClients::page(new GatewayResponse(new Vdt(), '{"route":"other"}')));

        $this->expectException(RefusedRequestException::class);

        self::requestOf(['lines' => $other['lines'] ?? ''] + BrowserPages::posted($waiting, 'SUITE'));
    }

    public function testLinesKeptChangedAreRefused(): void
    {
        $waiting = HtmlClients::page(new GatewayResponse(new Vdt(), '{}'), ['content' => ['abc']]
        + BrowserPages::posted(self::pageWithAFieldOf5(), 'ENVOI'));
        $lines = str_replace('abc', replace: 'abcdefgh', subject: BrowserPages::hiddenValues($waiting)['lines'] ?? '');

        $this->expectException(RefusedRequestException::class);

        self::requestOf(['lines' => $lines] + BrowserPages::posted($waiting, 'SUITE'));
    }

    public function testLinesPostedWithoutInputAreNotThoseKept(): void
    {
        $waiting = HtmlClients::page(new GatewayResponse(new Vdt(), '{}'), ['content' => ['abc']]
        + BrowserPages::posted(self::pageWithAFieldOf5(), 'ENVOI'));

        $request = self::requestOf(['content' => ['other']] + BrowserPages::posted($waiting, 'SUITE'));

        self::assertSame(['abc'], $request->content);
    }

    public function testAnInputChangedGetsTheErrorLoggedAsAWarning(): void
    {
        $router = Routers::responding(static fn() => RunCommand::readInput(
            Vdt::text('home'),
            new InputCommand(new InputField(new Span(new Position(5, 1), 5))),
        ));
        $logger = new MemoryLogger();
        $runner = new ServiceRunner(
            new Service(
                new Sessions(new ContextSerializer($router), $router),
                (new MessagesXmlParser())->defaults(),
                logger: $logger,
            ),
            HtmlClients::client(),
        );
        $home = (string) $runner->handle(HttpRequests::to('Mozilla/5.0'))->getBody();
        $logger->records = [];

        $html = (string) $runner->handle(HttpRequests::posting('Mozilla/5.0', [], ['input' => self::INPUT]
        + BrowserPages::posted($home, 'ENVOI')))->getBody();

        self::assertStringContainsString(
            (new MessagesXmlParser())->defaults()->get(FrameworkMessage::Error),
            BrowserPages::shownLine($html, 0),
        );
        self::assertSame(
            [[LogLevel::WARNING, 'Request refused']],
            array_map(static fn(array $record) => [$record[0], $record[1]], $logger->records),
        );
    }

    /**
     * A page reading a field of 5 characters on row 5, validated with Envoi
     */
    private static function pageWithAFieldOf5(): string
    {
        return HtmlClients::page(
            new GatewayResponse(new Vdt(), '{}', new InputCommand(new InputField(new Span(new Position(5, 1), 5)))),
        );
    }

    /**
     * The request the client reads from what the browser posts
     *
     * @param array<string, mixed> $form
     */
    private static function requestOf(array $form): GatewayRequest
    {
        return HtmlClients::client()
            ->exchange(HttpRequests::posting('Mozilla/5.0', [], $form), HtmlClients::SERVICE_URL)
            ->request();
    }
}
