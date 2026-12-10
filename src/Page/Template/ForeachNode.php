<?php

declare(strict_types=1);

namespace MiniPaviService\Page\Template;

use MiniPaviService\InvalidValueException;
use MiniPaviService\Xml\XmlLocation;

/**
 * <foreach items="services" as="service" row="5" step="4">: draws its children once
 * per item, each item step rows below the previous one. Children rows are relative
 * to the first row of the item (0 = first row). Inside, {{service}} is the item and
 * {{loop.index}} (from 1), loop.count, loop.first and loop.last describe the loop.
 */
final readonly class ForeachNode implements Node
{
    /**
     * @param ForeachLoop $loop its attributes: the items, the name of each, their rows
     * @param Nodes $children drawn once per item
     * @param XmlLocation $location of the <foreach>, for its errors
     */
    public function __construct(
        private ForeachLoop $loop,
        private Nodes $children,
        private XmlLocation $location,
    ) {}

    public function elements(Scope $scope): array
    {
        try {
            $items = $scope->value($this->loop->items);
        } catch (InvalidValueException $e) {
            throw new TemplateException($this->location->errorMessage('foreach', $e->getMessage()), previous: $e);
        }
        // A Traversable is read as the list of its items (Scope::value())
        if (!is_array($items)) {
            throw new TemplateException($this->location->errorMessage(
                'foreach',
                "{{{$this->loop->items}}} is not a list (" . get_debug_type($items) . ')',
            ));
        }
        $items = array_values($items);

        $start = $scope->rows()->rowOf($this->loop->row);
        $count = count($items);
        $elements = [];
        foreach ($items as $i => $item) {
            $itemScope = $scope->with(
                [
                    $this->loop->as => $item,
                    'loop' => [
                        'index' => $i + 1,
                        'count' => $count,
                        'first' => $i === 0,
                        'last' => $i === ($count - 1),
                    ],
                ],
                $start + ($i * $this->loop->step),
            );
            array_push($elements, ...$this->children->elements($itemScope));
        }
        return $elements;
    }
}
