<?php

declare(strict_types=1);

namespace MiniPaviService\Gateway\Command;

use MiniPaviService\InvalidValueException;
use MiniPaviService\Minitel\InputValues;
use MiniPaviService\Minitel\PageInput;

/**
 * A ReadingCommand with what its input is prefilled with (none by default), checked by the
 * input (PageInput::checkPrefill()): an input field's (InputCommand) or a form's
 * (FormCommand)
 */
abstract readonly class PrefilledCommand implements ReadingCommand
{
    public InputValues $prefill;

    /**
     * @param PageInput $input what is read, which checks the prefill
     * @param ?InputValues $prefill what the input is prefilled with; null: none
     *
     * @throws InvalidValueException for a prefill the input can't take
     */
    protected function __construct(PageInput $input, ?InputValues $prefill)
    {
        $this->prefill = $prefill ?? InputValues::none();
        $input->checkPrefill($this->prefill);
    }

    /**
     * The session's: this service is called back with what was typed, in this session
     */
    final public function contextSent(SessionContexts $contexts): string
    {
        return $contexts->session();
    }
}
