<?php

declare(strict_types=1);

namespace MiniPaviService\Tests\Client\Html\HtmlClient;

use MiniPaviService\Client\Html\HtmlClient;
use MiniPaviService\Client\Html\HtmlCommandRenderer;
use MiniPaviService\Client\Html\HtmlExchange;
use MiniPaviService\Client\Html\HtmlField;
use MiniPaviService\Client\Html\HtmlForm;
use MiniPaviService\Client\Html\HtmlInput;
use MiniPaviService\Client\Html\HtmlPageState;
use MiniPaviService\Client\Html\PostedForm;
use MiniPaviService\Gateway\Command\CallMode;
use MiniPaviService\Gateway\Command\Command;
use MiniPaviService\Gateway\Command\FormCommand;
use MiniPaviService\Gateway\Command\InputCommand;
use MiniPaviService\Gateway\Command\ServiceCallCommand;
use MiniPaviService\Gateway\GatewayRequest;
use MiniPaviService\Gateway\GatewayResponse;
use MiniPaviService\Minitel\FormField;
use MiniPaviService\Minitel\FunctionKey;
use MiniPaviService\Minitel\InputDisplay;
use MiniPaviService\Minitel\InputField;
use MiniPaviService\Minitel\InputForm;
use MiniPaviService\Minitel\Mask;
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
 * What was typed in an input, after a response without one (e.g. waiting for a key), as the
 * gateway keeps it (MiniPavi 1.6.1): only a new input command empties its lines, which it sends
 * again with each key until then, and the Minitel still shows the field as it was typed in,
 * until something is drawn over it
 */
#[CoversClass(HtmlClient::class)]
#[CoversClass(HtmlCommandRenderer::class)]
#[CoversClass(HtmlExchange::class)]
#[CoversClass(HtmlField::class)]
#[CoversClass(HtmlForm::class)]
#[CoversClass(HtmlInput::class)]
#[CoversClass(HtmlPageState::class)]
#[CoversClass(PostedForm::class)]
final class HtmlClientTypedLinesTest extends TestCase
{
    public function testAKeyAfterAResponseWithoutInputSendsTheLinesTypedBefore(): void
    {
        $waiting = self::typedIn(self::textField(), ['XY'], new GatewayResponse(Vdt::text('Wait'), '{"n":1}'));

        self::assertEquals(
            new GatewayRequest(FunctionKey::Next, ['XY'], '{"n":1}'),
            self::requestOf($waiting, 'SUITE'),
        );
    }

    public function testTheLinesTypedAreSentAgainUntilANewInput(): void
    {
        $waiting = self::typedIn(self::textField(), ['XY'], new GatewayResponse(Vdt::text('Wait'), '{"n":1}'));
        $stillWaiting = HtmlClients::page(
            new GatewayResponse(Vdt::text('Again'), '{"n":2}'),
            BrowserPages::posted($waiting, 'SUITE'),
        );
        self::assertEquals(
            new GatewayRequest(FunctionKey::Previous, ['XY'], '{"n":2}'),
            self::requestOf($stillWaiting, 'RETOUR'),
        );

        // A new input: its own lines, what is typed in it
        $input = HtmlClients::page(
            new GatewayResponse(new Vdt(), '{"n":3}', self::textField()),
            BrowserPages::posted($stillWaiting, 'SUITE'),
        );
        self::assertEquals(new GatewayRequest(FunctionKey::Send, [''], '{"n":3}'), self::requestOf($input, 'ENVOI'));
    }

    public function testEachLineTypedIsSentAgainInItsOrder(): void
    {
        $form = new FormCommand(new InputForm([
            new FormField('name', new Span(new Position(1, 7), 4)),
            new FormField('city', new Span(new Position(2, 7), 4)),
        ]));

        $waiting = self::typedIn($form, ['Al', ''], new GatewayResponse(new Vdt(), '{}'));

        self::assertSame(['Al', ''], self::requestOf($waiting, 'SUITE')->content);
    }

    public function testACallAtOnceAfterAResponseWithoutInputSendsTheLinesTypedBefore(): void
    {
        $waiting = self::typedIn(self::textField(), ['XY'], new GatewayResponse(Vdt::text('Wait'), '{"n":1}'));
        $service = new QueuedResponder(new GatewayResponse(Vdt::text('Called'), '{"n":3}'));

        HtmlClients::page(
            new GatewayResponse(
                new Vdt(),
                '{"n":2}',
                new ServiceCallCommand(HtmlClients::SERVICE_URL, CallMode::Direct),
            ),
            BrowserPages::posted($waiting, 'SUITE'),
            service: $service,
        );

        self::assertEquals([new GatewayRequest(null, ['XY'], '{"n":2}')], $service->requests);
    }

    public function testTheLinesTypedArePostedAgainWhenLeavingIsBlocked(): void
    {
        $waiting = self::typedIn(self::textField(), ['XY'], new GatewayResponse(Vdt::text('Wait'), '{"n":1}'));

        $blocked = HtmlClients::page(
            new GatewayResponse(new Vdt(), '{}', HtmlClients::leaving()),
            BrowserPages::posted($waiting, 'SOMMAIRE'),
        );

        self::assertEquals(
            new GatewayRequest(FunctionKey::Next, ['XY'], '{"n":1}'),
            self::requestOf($blocked, 'SUITE'),
        );
        // The page as it was: the field as typed in, the response written from the cursor,
        // after what was typed
        self::assertSame('Type: XYWait....', rtrim(BrowserPages::shownLine($blocked, row: 1)));
    }

    public function testATextFieldStaysDrawnAsTypedInAfterAResponseWithoutInput(): void
    {
        $waiting = self::typedIn(
            self::textField(),
            ['XY'],
            new GatewayResponse(Vdt::position(new Position(row: 3))->append(Vdt::text('Wait')), '{}'),
        );

        // Over the screen it was typed in, under the response
        self::assertSame('Type: XY........', rtrim(BrowserPages::shownLine($waiting, row: 1)));
        self::assertSame('Wait', rtrim(BrowserPages::shownLine($waiting, row: 3)));
        self::assertSame([], BrowserPages::fields($waiting));
    }

    public function testItStaysDrawnAfterSeveralResponsesWithoutInput(): void
    {
        $waiting = self::typedIn(self::textField(), ['XY'], new GatewayResponse(new Vdt(), '{}'));

        $stillWaiting = HtmlClients::page(
            new GatewayResponse(Vdt::position(new Position(row: 1, col: 9))->append(Vdt::text('!')), '{}'),
            BrowserPages::posted($waiting, 'SUITE'),
        );

        // Drawn once: what the response drew over it shows
        self::assertSame('Type: XY!.......', rtrim(BrowserPages::shownLine($stillWaiting, row: 1)));
    }

    public function testTheFieldIsDrawnWithItsEmptyCellsCharacterCutToItsLength(): void
    {
        $field = new InputField(new Span(new Position(1, 7), 4), display: new InputDisplay(spaceChar: '-'));

        $waiting = self::typedIn(new InputCommand($field), ['ABCDEF'], new GatewayResponse(new Vdt(), '{}'));

        self::assertSame('Type: ABCD', rtrim(BrowserPages::shownLine($waiting, row: 1)));
        $waiting = self::typedIn(new InputCommand($field), ['A'], new GatewayResponse(new Vdt(), '{}'));
        self::assertSame('Type: A---', rtrim(BrowserPages::shownLine($waiting, row: 1)));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function emptyCellsCharacters(): iterable
    {
        // The gateway takes its first character, a space if it has none (MiniPavi 1.6.1,
        // MiniPavi::addCommandInputTxt())
        yield 'several' => ['-+', 'Type: A---|'];
        yield 'none' => ['', 'Type: A   |'];
    }

    #[DataProvider('emptyCellsCharacters')]
    public function testTheFieldIsDrawnWithTheFirstCharacterOfItsEmptyCells(string $spaceChar, string $shown): void
    {
        $field = new InputField(new Span(new Position(1, 7), 4), display: new InputDisplay(spaceChar: $spaceChar));

        $waiting = self::typedIn(
            new InputCommand($field),
            ['A'],
            new GatewayResponse(Vdt::position(new Position(1, 11))->append(Vdt::text('|')), '{}'),
        );

        self::assertSame($shown, rtrim(BrowserPages::shownLine($waiting, row: 1)));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function formEmptyCellsCharacters(): iterable
    {
        yield 'several' => ['-+', 'Type: A---|'];
        // The gateway draws a form's with dots if it has none (MiniPavi 1.6.1,
        // MiniPavi::addCommandInputForm()), not with spaces as a field's
        yield 'none' => ['', 'Type: A...|'];
    }

    #[DataProvider('formEmptyCellsCharacters')]
    public function testAFormIsDrawnWithTheFirstCharacterOfItsEmptyCells(string $spaceChar, string $shown): void
    {
        $form = new FormCommand(new InputForm([new FormField(
            'name',
            new Span(new Position(1, 7), 4),
        )], display: new InputDisplay(spaceChar: $spaceChar)));

        $waiting = self::typedIn(
            $form,
            ['A'],
            new GatewayResponse(Vdt::position(new Position(1, 11))->append(Vdt::text('|')), '{}'),
        );

        self::assertSame($shown, rtrim(BrowserPages::shownLine($waiting, row: 1)));
    }

    public function testAMaskedFieldStaysDrawnWithItsMask(): void
    {
        $field = new InputField(new Span(new Position(1, 7), 6), mask: new Mask('*'));

        $waiting = self::typedIn(new InputCommand($field), ['1234'], new GatewayResponse(new Vdt(), '{}'));

        self::assertSame('Type: ****..', rtrim(BrowserPages::shownLine($waiting, row: 1)));
        // Sent as it was typed
        self::assertSame(['1234'], self::requestOf($waiting, 'SUITE')->content);
    }

    public function testAMessageStaysDrawnLineByLine(): void
    {
        $message = new InputCommand(new InputField(new Span(new Position(1, 7), 5), lines: 2));

        $waiting = self::typedIn($message, ['ab', 'cd'], new GatewayResponse(new Vdt(), '{}'));

        self::assertSame('Type: ab...', rtrim(BrowserPages::shownLine($waiting, row: 1)));
        self::assertSame('      cd...', rtrim(BrowserPages::shownLine($waiting, row: 2)));
    }

    public function testAFormStaysDrawnFieldByField(): void
    {
        $form = new FormCommand(new InputForm([
            new FormField('name', new Span(new Position(1, 7), 4)),
            new FormField('code', new Span(new Position(2, 7), 3), new Mask('#')),
        ]));

        $waiting = self::typedIn($form, ['Al', '12'], new GatewayResponse(new Vdt(), '{}'));

        self::assertSame('Type: Al..', rtrim(BrowserPages::shownLine($waiting, row: 1)));
        self::assertSame('      ##.', rtrim(BrowserPages::shownLine($waiting, row: 2)));
    }

    public function testAResponseClearingTheScreenClearsTheField(): void
    {
        $waiting = self::typedIn(
            self::textField(),
            ['XY'],
            new GatewayResponse(Vdt::clearScreen()->append(Vdt::text('New')), '{}'),
        );

        self::assertSame('New', trim(BrowserPages::shownText($waiting)));
    }

    public function testANewFieldHidesWhatIsDrawnUnderIt(): void
    {
        // The same field again, without clearing the screen: the gateway draws it over what
        // was typed in it, the page's input showing its own text there
        $again = self::typedIn(
            self::textField(),
            ['XY'],
            new GatewayResponse(Vdt::line0('Wrong'), '{}', self::textField()),
        );

        self::assertSame('Type:', rtrim(BrowserPages::shownLine($again, row: 1)));
        self::assertSame([''], array_column(BrowserPages::fields($again), 'value'));
        // Typed in again, then a response without input: drawn as typed in this time
        $waiting = HtmlClients::page(new GatewayResponse(new Vdt(), '{}'), ['content' => ['Z']]
        + BrowserPages::posted($again, 'ENVOI'));
        self::assertSame('Type: Z.........', rtrim(BrowserPages::shownLine($waiting, row: 1)));
    }

    public function testAFieldStaysDrawnUnderANewInputElsewhere(): void
    {
        // Without clearing the screen, the gateway draws the new field elsewhere: the one typed
        // in still shows
        $elsewhere = self::typedIn(
            self::textField(),
            ['XY'],
            new GatewayResponse(new Vdt(), '{}', new InputCommand(new InputField(new Span(new Position(3, 7), 10)))),
        );

        self::assertSame('Type: XY........', rtrim(BrowserPages::shownLine($elsewhere, row: 1)));
        self::assertSame(
            [['value' => '', 'style' => BrowserPages::place(new Position(3, 7), length: 10)]],
            BrowserPages::fields($elsewhere),
        );
    }

    public function testAFieldHidesWhatTheServiceDrewUnderIt(): void
    {
        // The gateway draws the field after the response's content, over it
        $page = HtmlClients::page(
            new GatewayResponse(
                Vdt::position(new Position(row: 1))->append(Vdt::text('Type: under it')),
                '{}',
                self::textField(),
            ),
        );

        self::assertSame('Type:', rtrim(BrowserPages::shownLine($page, row: 1)));
        // Under each of its cells, whatever was drawn or not before it
        $page = HtmlClients::page(
            new GatewayResponse(Vdt::position(new Position(1, 12))->append(Vdt::text('X')), '{}', self::textField()),
        );
        self::assertSame('', rtrim(BrowserPages::shownLine($page, row: 1)));
    }

    /**
     * A field 10 cells long after "Type: " on row 1
     */
    private static function textField(): InputCommand
    {
        return new InputCommand(new InputField(new Span(new Position(1, 7), 10)));
    }

    /**
     * The page showing the response, after the lines were typed in the input and sent with
     * Envoi: the input is the first page's, with "Type: " before it
     *
     * @param list<string> $lines
     */
    private static function typedIn(Command $input, array $lines, GatewayResponse $response): string
    {
        $page = HtmlClients::page(
            new GatewayResponse(Vdt::position(new Position(row: 1))->append(Vdt::text('Type: ')), '{}', $input),
        );

        return HtmlClients::page($response, ['content' => $lines] + BrowserPages::posted($page, 'ENVOI'));
    }

    /**
     * The request the page sends when the key is pressed on it, as the browser posts it
     */
    private static function requestOf(string $html, string $key): GatewayRequest
    {
        return HtmlClients::client()
            ->exchange(
                HttpRequests::posting('Mozilla/5.0', [], BrowserPages::posted($html, $key)),
                HtmlClients::SERVICE_URL,
            )
            ->request();
    }
}
