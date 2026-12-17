<?php

declare(strict_types=1);

namespace MiniPaviService\Controller\Pagination;

use MiniPaviService\Controller\AbstractController;
use MiniPaviService\Controller\ControllerState;
use MiniPaviService\Controller\Parameters\ParametersType;
use MiniPaviService\Controller\Request;
use MiniPaviService\Controller\Response;
use MiniPaviService\InvalidValueException;
use MiniPaviService\Minitel\FunctionKey;
use MiniPaviService\Page;

/**
 * Controller showing a PaginatedList one page at a time, its page index kept in the context
 * (PageParameters): Suite and Retour change page, Répétition redraws it, and OtherKeys handle
 * the other keys. The template gets the list's pageData() and Paginator::toArray(), whose
 * keys (page, pageCount, itemCount, perPage, firstItem, lastItem) the list's can't give.
 *
 * @extends AbstractController<PageParameters>
 */
final class PaginatedController extends AbstractController
{
    /**
     * @param Page $page shown, with its messages
     * @param PaginatedList $list items shown
     * @param OtherKeys $otherKeys what the keys other than Suite, Retour and Répétition do
     * @param int $itemsPerPage number of items per page (at least 1): as many as the page
     *                          has room for
     * @param OpeningPage $opening page it opens at, when a ChangePage switches to it
     *
     * @throws InvalidValueException for less than one item per page
     */
    public function __construct(
        private readonly Page $page,
        private readonly PaginatedList $list,
        private readonly OtherKeys $otherKeys,
        private readonly int $itemsPerPage,
        private readonly OpeningPage $opening = OpeningPage::Given,
    ) {
        Paginator::checkPerPage($itemsPerPage);
    }

    public function parametersType(): ParametersType
    {
        return ParametersType::of(PageParameters::class);
    }

    protected function onInit(Request $request): Response
    {
        return $this->shown($request, $this->opening->index($request->parameters))->display();
    }

    protected function onDisplay(Request $request): Response
    {
        return $this->shown($request, $request->parameters->page)->display();
    }

    protected function onInitInput(Request $request): Response
    {
        return $this->shown($request, $request->parameters->page)->stay();
    }

    protected function onReadInput(Request $request): Response
    {
        $page = $this->shown($request, $request->parameters->page);

        return match ($request->functionKey()) {
            FunctionKey::Next => $page->next(),
            FunctionKey::Previous => $page->previous(),
            FunctionKey::Refresh => $page->display(),
            default => $this->otherKeys->respond($request, $page),
        };
    }

    /**
     * Page at index, for the request
     *
     * @param Request<ControllerState, PageParameters> $request
     */
    private function shown(Request $request, int $index): ShownPage
    {
        return new ShownPage(
            $this->page,
            $this->list,
            $request,
            new Paginator($this->list->itemCount(), $this->itemsPerPage, $index),
        );
    }
}
