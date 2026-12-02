<?php

declare(strict_types=1);

namespace MiniPaviService\Page;

use MiniPaviService\Gateway\Command\ReadingCommand;
use MiniPaviService\Message\Message;
use MiniPaviService\Message\Messages;
use MiniPaviService\Minitel\InputValues;
use MiniPaviService\Minitel\Terminal;
use MiniPaviService\Page;
use MiniPaviService\Vdt\Vdt;
use MiniPaviService\Vdt\Videotex;

/**
 * Page of the page XML format (PageXmlParser): sets the Minitel up, clears the screen and
 * draws its content, static or a template; reads its input field or form if it has one; has its
 * messages, the service's with those it redefines
 */
final readonly class MinitelPage implements Page
{
    /**
     * @param Messages $messages the page's
     * @param ?ReadingCommand $input the command reading its field or form, without prefill;
     *                              null: none
     */
    public function __construct(
        private Content $content,
        private Messages $messages,
        private ?ReadingCommand $input = null,
        private Setup $setup = new Setup(),
    ) {}

    /**
     * The setup, a clear screen, the cursor off, then the content, drawn for data (the
     * variables of a template; a static page doesn't use them)
     *
     * @param array<string, mixed> $data
     */
    public function display(Terminal $terminal, array $data = []): Vdt
    {
        return Vdt::join(
            $this->setup->toVdt(),
            Vdt::clearScreen(),
            new Vdt(Videotex::CURSOR_OFF),
            $this->content->display($data)->toVdt($terminal),
        );
    }

    public function inputCommand(?InputValues $prefill = null): ?ReadingCommand
    {
        return $this->input?->prefilledWith($prefill ?? InputValues::none());
    }

    public function inputValues(array $content): InputValues
    {
        return $this->input?->valuesOf($content) ?? InputValues::lines(...$content);
    }

    public function message(Message $message, array $variables = []): string
    {
        return $this->messages->get($message, $variables);
    }
}
