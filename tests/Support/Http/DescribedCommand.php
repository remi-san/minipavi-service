<?php

declare(strict_types=1);

namespace MiniPaviService\Tests\Support\Http;

use MiniPaviService\Gateway\Command\CommandSender;
use MiniPaviService\Gateway\Command\FormCommand;
use MiniPaviService\Gateway\Command\InputCommand;
use MiniPaviService\Gateway\Command\ServiceCallCommand;
use MiniPaviService\Gateway\Command\WaitForKeyCommand;

/**
 * Says what a command asked the gateway to do
 *
 * @implements CommandSender<string>
 */
final class DescribedCommand implements CommandSender
{
    public function waitForKey(WaitForKeyCommand $command): string
    {
        return 'wait for a key';
    }

    public function readInput(InputCommand $command): string
    {
        return 'read an input of ' . $command->field->lines . ' line(s)';
    }

    public function readForm(FormCommand $command): string
    {
        return 'read a form of ' . \count($command->form->fields) . ' field(s)';
    }

    public function callService(ServiceCallCommand $command): string
    {
        return 'call ' . $command->url . ' (' . $command->mode->name . ')';
    }
}
