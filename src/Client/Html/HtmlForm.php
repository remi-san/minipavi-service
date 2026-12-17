<?php

declare(strict_types=1);

namespace MiniPaviService\Client\Html;

use MiniPaviService\Gateway\GatewayResponse;
use MiniPaviService\Gateway\RefusedRequestException;
use MiniPaviService\InvalidValueException;
use MiniPaviService\Message\FrameworkMessage;
use MiniPaviService\Message\Messages;
use MiniPaviService\Minitel\FunctionKey;
use MiniPaviService\Minitel\InputForm;
use MiniPaviService\Minitel\ScreenSize;
use MiniPaviService\Vdt\Compactor;
use MiniPaviService\Vdt\DrawingLimit;
use MiniPaviService\Vdt\Screen\Screen;
use MiniPaviService\Vdt\Vdt;
use Psr\Http\Message\ServerRequestInterface;

/**
 * The page of HtmlClient, a form, both ways: render() draws the screen with the input's fields
 * over it and the function keys under it; read() gives back what the page posted (PostedForm).
 * Inline CSS, no JavaScript: its only other resource is its font, at its own URL (HtmlFont),
 * which the browser keeps from one page to the next.
 */
final readonly class HtmlForm
{
    /**
     * The most bytes read of each hidden value the page posts back (read()): its screen's
     * Videotex (its base64 not decoded beyond that of these bytes), its input's JSON, and its
     * lines all together, which are also no more than an input has. What the browser posts
     * may be anything, and the screen is parsed again to draw the next page; a real page posts far
     * less (a screen written again from what it shows, about a screen's worth: Compactor; an
     * input of 30 fields at most). In roll mode, a screen showing half a tall character a
     * scroll split is written with the scrolls between its characters (StillShownWriter):
     * still bounded by the screen, a few bytes a scrolled row in use, but a screen contrived
     * to scroll before each of its characters can take about 32 KB, so isn't sure to be read
     */
    public const MAX_POSTED_BYTES = 32 * 1024;

    /**
     * The most cells the screen the page posts back may draw (read(), DrawingLimit): parsing
     * it costs what it draws, not its bytes, as a REP draws up to 63 characters and a CAN up
     * to 40 spaces in 2 bytes. Text draws a cell for each byte, so a screen of
     * MAX_POSTED_BYTES drawing nothing more is read
     */
    public const MAX_POSTED_CELLS = self::MAX_POSTED_BYTES;

    /**
     * The most bytes read of the context the page posts back (read()): no context a page
     * holds is longer than a response's (GatewayResponse::MAX_CONTEXT_LENGTH characters), each
     * character of 4 bytes at most in UTF-8. What the browser posts may be anything, and the
     * context is hashed to open what is sealed to it, then read by the service
     *
     * @var int
     */
    public const MAX_POSTED_CONTEXT_BYTES = 4 * GatewayResponse::MAX_CONTEXT_LENGTH;

    // Names of the form's fields
    private const KEY = 'key';
    private const CONTENT = 'content';
    private const CONTEXT = 'context';
    private const INPUT = 'input';
    private const LINES = 'lines';
    private const SCREEN = 'screen';

    // The page around the screen. A field is underlined with its background, as a border
    // would take a pixel of the cell from its text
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

    /**
     * @param PageSeal $seal signs the page's input, and the lines kept without one, for its
     *                       context, so that the browser can't change them, nor post them with
     *                       another context
     * @param Messages $messages the service's: the labels of the keys, and the error leaving it
     * @param HtmlInputJson $inputs how the input is posted back with the page
     * @param Compactor $compactor writes the screen again from what it shows, to post it back
     */
    public function __construct(
        private HtmlRenderer $renderer,
        private PageSeal $seal,
        private Messages $messages,
        private HtmlInputJson $inputs = new HtmlInputJson(),
        private Compactor $compactor = new Compactor(),
    ) {}

    /**
     * The page showing its screen, with the fields of its input, the keys, and, hidden, its
     * context, its input (sealed to the context) and its screen (written again from what it
     * shows) to post back. Without an input, it posts back its lines, those the gateway still
     * has, sealed to the context too
     *
     * @param string $serviceUrl URL of the service's script: the page's title, in the browser,
     *                           and where its font is (HtmlPath::Font)
     */
    public function render(HtmlPageState $page, string $serviceUrl): string
    {
        $screen = $this->compactor->compact($page->screen);
        $input = $page->input;
        $context = $page->context;
        $hidden =
            self::hidden(self::CONTEXT, $context)
            . self::hidden(self::INPUT, $this->seal->seal(
                $input === null ? '' : $this->inputs->encode($input),
                $context,
            ))
            . self::hidden(self::SCREEN, base64_encode($screen->toString()))
            . (
                $input === null
                    ? self::hidden(self::LINES, $this->seal->seal($this->inputs->encodeLines($page->lines), $context))
                    : ''
            );

        return (
            '<!doctype html><html><head><meta charset="utf-8">'
            . '<meta name="viewport" content="width=device-width, initial-scale=1">'
            . '<title>'
            . Html::escape($serviceUrl)
            . '</title><style>'
            . $this->renderer->style(HtmlPath::Font->url($serviceUrl))
            . self::STYLE
            . '</style></head>'
            . '<body><form method="post" class="page">'
            . $this->renderer->render(self::screenUnder($input, Screen::of($screen)), $this->fields($input))
            . $hidden
            . $this->keys($input)
            . '</form></body></html>'
        );
    }

    /**
     * The page as it was, its screen with FrameworkMessage::WebLeave on line 0: a key leaving
     * the service is blocked, the user staying where they were
     *
     * @param string $serviceUrl URL of the service's script (render())
     */
    public function renderLeaving(HtmlPageState $page, string $serviceUrl): string
    {
        return $this->render(
            $page->withDrawn(Vdt::line0($this->messages->get(FrameworkMessage::WebLeave))),
            $serviceUrl,
        );
    }

    /**
     * What the page posted back with a key; null without a key (e.g. the first request). Its
     * input is the one sealed to its context, the lines typed held to it, as the gateway holds
     * them (HtmlInput::typed()); without an input, its lines are the ones sealed to its context
     *
     * @throws RefusedPageException for a page posted back with a hidden value over
     *                              MAX_POSTED_BYTES (its screen, before it is decoded too;
     *                              its input; its lines), with a context over
     *                              MAX_POSTED_CONTEXT_BYTES, with a screen drawing more than
     *                              MAX_POSTED_CELLS cells, with more lines than an input
     *                              has, with a key its input isn't validated with, or with
     *                              an input, or lines kept, sealed to another context
     *                              (PageSeal::open())
     * @throws RefusedRequestException for an input, or lines kept, that the signer didn't
     *                                 sign, or past their lifetime (PageSigner::verify())
     */
    public function read(ServerRequestInterface $request): ?PostedForm
    {
        $form = PostedValues::of($request->getParsedBody());
        $key = FunctionKey::tryFrom($form->text(self::KEY));
        if ($key === null) {
            return null;
        }
        $bound = new PostedBound(self::MAX_POSTED_BYTES);
        $screen = self::screen($bound->base64($form, self::SCREEN));
        $context = (new PostedBound(self::MAX_POSTED_CONTEXT_BYTES))->text($form, self::CONTEXT);
        $input = $this->inputs->decode($this->seal->open($bound->text($form, self::INPUT), $context));
        $input?->checkValidatedWith($key);
        // No more lines than an input has: a form's fields, or a message's, one per row
        $typed = $bound->texts($form, self::CONTENT, max(InputForm::MAX_FIELDS, ScreenSize::ROWS));

        return new PostedForm(
            $key,
            new HtmlPageState(
                $screen,
                $input,
                $context,
                $input?->typed($typed) ?? $this->keptLines($bound->text($form, self::LINES), $context),
            ),
        );
    }

    /**
     * The lines kept without an input, as the page posted them back, sealed to its context
     *
     * @return list<string>
     *
     * @throws RefusedRequestException if the signer didn't sign them, or they are past their
     *                                 lifetime
     * @throws RefusedPageException if they were sealed to another context
     */
    private function keptLines(string $sealed, string $context): array
    {
        return $this->inputs->decodeLines($this->seal->open($sealed, $context));
    }

    /**
     * The screen posted back, if it draws no more than MAX_POSTED_CELLS cells (DrawingLimit),
     * and is raw Videotex new Vdt() takes (no byte from 0x80)
     *
     * @throws RefusedPageException if it draws more, or has a byte from 0x80
     */
    private static function screen(string $posted): Vdt
    {
        try {
            return (new DrawingLimit(self::MAX_POSTED_CELLS))->check(new Vdt($posted));
        } catch (InvalidValueException $e) {
            throw new RefusedPageException($e->getMessage(), previous: $e);
        }
    }

    /**
     * The screen under the fields of the input, if any (HtmlInput::over())
     */
    private static function screenUnder(?HtmlInput $input, Screen $screen): Screen
    {
        return $input?->over($screen) ?? $screen;
    }

    /**
     * The fields of the input, over the screen, prefilled; the first has the focus. A masked
     * field is a password input: the browser shows its own dots for what is typed
     */
    private function fields(?HtmlInput $input): string
    {
        $fields = '';
        foreach ($input->fields ?? [] as $index => $field) {
            $fields .=
                '<input class="field"'
                . ($field->isMasked() ? ' type="password"' : '')
                . ' name="'
                . self::CONTENT
                . '[]" maxlength="'
                . $field->span->length
                . '"'
                . ' value="'
                . Html::escape($field->text)
                . '"'
                . ' style="'
                . $this->renderer->place($field->span->start, $field->span->length)
                . '"'
                . ($index === 0 ? ' autofocus' : '')
                . ' autocomplete="off">';
        }

        return $fields;
    }

    /**
     * The function keys, in the Minitel's 2 × 4 layout (FunctionKey's order): those the
     * input doesn't accept are disabled. Envoi comes first in the form, as the key Enter
     * presses in a field.
     */
    private function keys(?HtmlInput $input): string
    {
        $buttons = '';
        foreach (FunctionKey::cases() as $position => $key) {
            $enabled = $input === null || $input->isValidatedWith($key);
            $button =
                '<button type="submit" name="'
                . self::KEY
                . '" value="'
                . $key->value
                . '" style="order: '
                . $position
                . '"'
                . ($enabled ? '' : ' disabled')
                . '>'
                . Html::escape($this->messages->get(FrameworkMessage::keyLabel($key)))
                . '</button>';
            $buttons = $key === FunctionKey::Send ? $button . $buttons : $buttons . $button;
        }

        return '<div class="keys">' . $buttons . '</div>';
    }

    private static function hidden(string $name, string $value): string
    {
        return '<input type="hidden" name="' . $name . '" value="' . Html::escape($value) . '">';
    }
}
