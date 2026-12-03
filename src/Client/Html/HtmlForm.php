<?php

declare(strict_types=1);

namespace MiniPaviService\Client\Html;

use MiniPaviService\Message\FrameworkMessage;
use MiniPaviService\Message\Messages;
use MiniPaviService\Minitel\FunctionKey;
use MiniPaviService\Vdt\ClearScreens;
use MiniPaviService\Vdt\Screen\Screen;
use MiniPaviService\Vdt\Vdt;
use Psr\Http\Message\ServerRequestInterface;

/**
 * The page of HtmlClient, a form, both ways: render() draws the page, the screen
 * (HtmlRenderer) with the fields of its input over it, the function keys under it (those the
 * input doesn't accept disabled), and, hidden, the context, the input and the screen so far;
 * read() gives back what the page posted (PostedForm). The page, its style and its fields are
 * this class's alone; the input is posted back as HtmlInputJson writes it. Self-contained:
 * inline CSS and font, no JavaScript.
 */
final readonly class HtmlForm
{
    // Names of the form's fields
    private const KEY = 'key';
    private const CONTENT = 'content';
    private const CONTEXT = 'context';
    private const INPUT = 'input';
    private const SCREEN = 'screen';

    // The page around the screen: HtmlRenderer::style() styles the screen, and sets --font,
    // which the page uses; HtmlRenderer::place() places the fields over it. A field is
    // underlined with its background, not a border, which would take a pixel of the cell
    // from its text (the Minitel font's glyphs fill the cell)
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
     * @param Messages $messages the service's: the labels of the keys, and the error leaving it
     * @param HtmlInputJson $inputs how the input is posted back with the page
     * @param ClearScreens $clearScreens what still shows of the screen, from its last clear
     *                                   screen
     */
    public function __construct(
        private HtmlRenderer $renderer,
        private Messages $messages,
        private HtmlInputJson $inputs = new HtmlInputJson(),
        private ClearScreens $clearScreens = new ClearScreens(),
    ) {}

    /**
     * The page showing the screen (from its last clear screen, what still shows), with the
     * fields of the input, the keys, and, hidden, the context and input to post back
     *
     * @param string $title of the page, in the browser (e.g. the URL of the service)
     */
    public function render(Vdt $screen, string $context, ?HtmlInput $input, string $title): string
    {
        $screen = $this->clearScreens->fromLast($screen);
        $hidden =
            self::hidden(self::CONTEXT, $context)
            . self::hidden(self::INPUT, $input === null ? '' : $this->inputs->encode($input))
            . self::hidden(self::SCREEN, base64_encode($screen->toString()));

        return (
            '<!doctype html><html><head><meta charset="utf-8">'
            . '<meta name="viewport" content="width=device-width, initial-scale=1">'
            . '<title>'
            . Html::escape($title)
            . '</title><style>'
            . $this->renderer->style()
            . self::STYLE
            . '</style></head>'
            . '<body><form method="post" class="page">'
            . $this->renderer->render(Screen::of($screen), $this->fields($input))
            . $hidden
            . $this->keys($input)
            . '</form></body></html>'
        );
    }

    /**
     * The page as it was, its screen with FrameworkMessage::WebLeave on line 0: a key leaving
     * the service is blocked, the user staying where they were
     *
     * @param string $title of the page, in the browser (e.g. the URL of the service)
     */
    public function renderLeaving(Vdt $screen, string $context, ?HtmlInput $input, string $title): string
    {
        return $this->render(
            $screen->append(Vdt::line0($this->messages->get(FrameworkMessage::WebLeave))),
            $context,
            $input,
            $title,
        );
    }

    /**
     * What the page posted back with a key; null without a key (e.g. the first request)
     */
    public function read(ServerRequestInterface $request): ?PostedForm
    {
        $form = PostedValues::of($request->getParsedBody());
        $key = FunctionKey::tryFrom($form->text(self::KEY));
        if ($key === null) {
            return null;
        }

        return new PostedForm(
            $key,
            $form->texts(self::CONTENT),
            $form->text(self::CONTEXT),
            new HtmlPageState(
                new Vdt((string) base64_decode($form->text(self::SCREEN), strict: true)),
                $this->inputs->decode($form->text(self::INPUT)),
            ),
        );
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
                . ($field->masked ? ' type="password"' : '')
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
