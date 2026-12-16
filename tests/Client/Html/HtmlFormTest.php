<?php

declare(strict_types=1);

namespace MiniPaviService\Tests\Client\Html;

use MiniPaviService\Client\Html\HtmlForm;
use MiniPaviService\Client\Html\HtmlInput;
use MiniPaviService\Client\Html\HtmlPageState;
use MiniPaviService\Client\Html\HtmlRenderer;
use MiniPaviService\Client\Html\PageSeal;
use MiniPaviService\Client\Html\PostedValues;
use MiniPaviService\Core\Context\Signing\UnsignedContext;
use MiniPaviService\Gateway\Command\InputCommand;
use MiniPaviService\Http\ContextPageSigner;
use MiniPaviService\Message\MessagesXmlParser;
use MiniPaviService\Minitel\FunctionKey;
use MiniPaviService\Minitel\InputField;
use MiniPaviService\Minitel\InputValues;
use MiniPaviService\Minitel\Mask;
use MiniPaviService\Minitel\Position;
use MiniPaviService\Minitel\Span;
use MiniPaviService\Tests\Support\Http\HttpRequests;
use MiniPaviService\Vdt\Screen\Screen;
use MiniPaviService\Vdt\Vdt;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The page's HTML as it is written (what the browser makes of it: the tests of
 * Tests\Client\Html\HtmlClient); the screen's own HTML is the HtmlRenderer tests'
 */
#[CoversClass(HtmlForm::class)]
#[CoversClass(PostedValues::class)]
final class HtmlFormTest extends TestCase
{
    // The page's style, after the screen's
    private const STYLE = <<<'CSS'
        :root { color-scheme: dark; }
        body { margin: 0; min-height: 100vh; display: flex; align-items: center; justify-content: center; background: #1c1c1c; }
        .page { font: var(--font); }
        .field { --underline: #888; padding: 0; border: 0;
            background: repeating-linear-gradient(90deg, var(--underline) 0 1px, transparent 1px 2px) bottom / 100% 1px no-repeat;
            color: #fff; caret-color: #fff; font: inherit; letter-spacing: 0; outline: none; }
        .field:focus { --underline: #fff; }
        .keys { display: grid; grid-template-columns: repeat(4, 1fr); gap: 6px; margin-top: 10px; }
        .keys button { padding: 6px 0; border: 0; border-radius: 3px; background: #6b4b32; color: #fff; font: inherit; cursor: pointer; }
        .keys button:disabled { opacity: .35; cursor: default; }
        CSS;

    public function testDrawsThePageWithItsFieldsAndKeys(): void
    {
        $renderer = self::renderer();
        $command = new InputCommand(
            new InputField(
                new Span(new Position(2, 3), 4),
                lines: 2,
                validWith: [FunctionKey::Send, FunctionKey::Guide],
            ),
            InputValues::lines('a"b'),
        );

        $html = self::form()
            ->render(
                new HtmlPageState(new Vdt("X\x0CY"), HtmlInput::ofField($command), '{"route":"home"}'),
                serviceUrl: 'http://example.org/<1>/index.php',
            );

        self::assertSame(
            '<!doctype html><html><head><meta charset="utf-8">'
            . '<meta name="viewport" content="width=device-width, initial-scale=1">'
            . '<title>http://example.org/&lt;1&gt;/index.php</title>'
            . '<style>'
            . $renderer->style('http://example.org/<1>/fonts/Minitel.ttf')
            . self::STYLE
            . '</style></head>'
            . '<body><form method="post" class="page">'
            // The screen from its last clear screen, with an input per line of the field over it
            . $renderer->render(
                Screen::of(new Vdt("\x0CY")),
                '<input class="field" name="content[]" maxlength="4" value="a&quot;b" style="'
                . $renderer->place(new Position(row: 2, col: 3), length: 4)
                . '" autofocus autocomplete="off">'
                . '<input class="field" name="content[]" maxlength="4" value="" style="'
                . $renderer->place(new Position(row: 3, col: 3), length: 4)
                . '" autocomplete="off">',
            )
            // Posted back: the context as it is, the input sealed to it (signed by an unsigned
            // context here: only its prefix, then the hash of the context)
            . '<input type="hidden" name="context" value="{&quot;route&quot;:&quot;home&quot;}">'
            . '<input type="hidden" name="input" value="page:'
            . hash('sha256', data: '{"route":"home"}')
            . '.{&quot;fields&quot;:['
            . '{&quot;row&quot;:2,&quot;col&quot;:3,&quot;length&quot;:4,&quot;text&quot;:&quot;a\&quot;b&quot;,'
            . '&quot;mask&quot;:&quot;&quot;,&quot;spaceChar&quot;:&quot;.&quot;},'
            . '{&quot;row&quot;:3,&quot;col&quot;:3,&quot;length&quot;:4,&quot;text&quot;:&quot;&quot;,'
            . '&quot;mask&quot;:&quot;&quot;,&quot;spaceChar&quot;:&quot;.&quot;}],'
            . '&quot;validWith&quot;:[&quot;ENVOI&quot;,&quot;GUIDE&quot;]}">'
            // The screen written again: before its last clear screen, off row 0, the character
            // a REP after it would repeat, then what shows, and the cursor after Y
            . '<input type="hidden" name="screen" value="'
            . base64_encode("\x1EX\x0CY\x1F\x41\x42")
            . '">'
            // Envoi first, the key Enter presses; shown in the Minitel's layout (their order)
            . '<div class="keys">'
            . '<button type="submit" name="key" value="ENVOI" style="order: 7">Envoi</button>'
            . '<button type="submit" name="key" value="SOMMAIRE" style="order: 0" disabled>Sommaire</button>'
            . '<button type="submit" name="key" value="ANNULATION" style="order: 1" disabled>Annulation</button>'
            . '<button type="submit" name="key" value="RETOUR" style="order: 2" disabled>Retour</button>'
            . '<button type="submit" name="key" value="REPETITION" style="order: 3" disabled>Répétition</button>'
            . '<button type="submit" name="key" value="GUIDE" style="order: 4">Guide</button>'
            . '<button type="submit" name="key" value="CORRECTION" style="order: 5" disabled>Correction</button>'
            . '<button type="submit" name="key" value="SUITE" style="order: 6" disabled>Suite</button>'
            . '</div>'
            . '</form></body></html>',
            $html,
        );
    }

    public function testAMaskedFieldIsAPasswordInput(): void
    {
        $renderer = self::renderer();
        $command = new InputCommand(new InputField(new Span(new Position(2, 3), 4), mask: new Mask('*')));

        $html = self::form()
            ->render(
                new HtmlPageState(input: HtmlInput::ofField($command), context: '{}'),
                serviceUrl: 'http://services/Svc/index.php',
            );

        // The browser shows its own dots for what is typed
        self::assertStringContainsString(
            '<input class="field" type="password" name="content[]" maxlength="4" value="" style="'
            . $renderer->place(new Position(row: 2, col: 3), length: 4)
            . '" autofocus autocomplete="off">',
            $html,
        );
    }

    /**
     * @return iterable<string, array{array<mixed>, list<string>}>
     */
    public static function postedLines(): iterable
    {
        yield 'in their order' => [['ab', 'cd'], ['ab', 'cd']];
        // As a browser could post them (content[3]=ab&content[1]=cd): the first line first
        yield 'with keys' => [[3 => 'ab', 1 => 'cd'], ['ab', 'cd']];
        // content[1][]=cd: not a line typed
        yield 'not text' => [['ab', ['cd']], ['ab', '']];
    }

    /**
     * @param array<mixed> $content
     * @param list<string> $lines
     */
    #[DataProvider('postedLines')]
    public function testReadsTheLinesTyped(array $content, array $lines): void
    {
        $posted = self::form()
            ->read(HttpRequests::posting(
                'Mozilla/5.0',
                [],
                [
                    'key' => 'ENVOI',
                    // An input of two fields of 5 characters
                    'input' => self::signed(
                        '{"fields":[{"row":1,"col":1,"length":5},{"row":2,"col":1,"length":5}],"validWith":["ENVOI"]}',
                    ),
                    'content' => $content,
                ],
            ));

        self::assertSame($lines, $posted?->page->lines);
    }

    public function testAScreenPostedBackThatIsntBase64IsEmpty(): void
    {
        $posted = self::form()
            ->read(HttpRequests::posting(
                'Mozilla/5.0',
                [],
                [
                    'key' => 'ENVOI',
                    'screen' => 'not base64!',
                    'input' => self::signed(''),
                    'lines' => self::signed('{"lines":[]}'),
                ],
            ));

        self::assertSame('', $posted?->page->screen->toString());
    }

    /**
     * @return iterable<string, array{array<string, string>}>
     */
    public static function postedWithoutAKey(): iterable
    {
        // The first request
        yield 'nothing' => [[]];
        // CNX: not a function key
        yield 'another key' => [['key' => 'CNX']];
    }

    /**
     * @param array<string, string> $form
     */
    #[DataProvider('postedWithoutAKey')]
    public function testReadsNothingWithoutAFunctionKey(array $form): void
    {
        self::assertNull(self::form()->read(HttpRequests::posting('Mozilla/5.0', [], $form)));
    }

    /**
     * A value of a page without context sealed as form() seals it: not signed, with the prefix
     * of a page's and the hash of the context
     */
    private static function signed(string $value): string
    {
        return self::seal()->seal($value, context: '');
    }

    private static function seal(): PageSeal
    {
        return new PageSeal(new ContextPageSigner(new UnsignedContext()));
    }

    private static function form(): HtmlForm
    {
        return new HtmlForm(self::renderer(), self::seal(), (new MessagesXmlParser())->defaults());
    }

    private static function renderer(): HtmlRenderer
    {
        return new HtmlRenderer();
    }
}
