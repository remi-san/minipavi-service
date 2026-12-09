<?php

declare(strict_types=1);

namespace MiniPaviService\Tests\Support\Service;

use MiniPaviService\Controller\ControllerState;
use MiniPaviService\Controller\Pagination\OtherKeys;
use MiniPaviService\Controller\Pagination\ShownPage;
use MiniPaviService\Controller\Request;
use MiniPaviService\Controller\Response;
use MiniPaviService\Controller\Response\ChangePage;
use MiniPaviService\Controller\Response\DisplayPage;
use MiniPaviService\Controller\Response\RunCommand;
use MiniPaviService\Minitel\FunctionKey;
use MiniPaviService\Tests\Support\Page\TestMessage;
use MiniPaviService\Vdt\Vdt;

/**
 * Other keys of a list: Envoi turns the page, Sommaire goes to the menu, Guide stays on the
 * page with its message welcome on line 0, Correction connects to the help service (HELP), the
 * page kept to be shown again on the return (ControllerState::Display), and Annulation shows
 * "Annulé" on line 0, the page kept to read its input again on the next key
 * (ControllerState::InitInput)
 */
final readonly class ListKeys implements OtherKeys
{
    public const HELP = 'https://example.org/help';

    public function respond(Request $request, ShownPage $page): Response
    {
        return match ($request->functionKey()) {
            FunctionKey::Summary => new ChangePage('menu'),
            FunctionKey::Send => $page->next(),
            FunctionKey::Guide => $page->stay(Vdt::line0($page->message(TestMessage::Welcome, ['name' => 'Léa']))),
            FunctionKey::Correction => RunCommand::connectTo(
                self::HELP,
                state: ControllerState::Display,
                parameters: $page->parameters(),
            ),
            FunctionKey::Cancel => new DisplayPage(
                Vdt::line0('Annulé'),
                ControllerState::InitInput,
                $page->parameters(),
            ),
            default => $page->stay(),
        };
    }
}
