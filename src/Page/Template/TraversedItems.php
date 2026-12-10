<?php

declare(strict_types=1);

namespace MiniPaviService\Page\Template;

/**
 * The items of the Traversable values of a template's data (a generator, an iterator...), each
 * read once while the page is displayed: a generator can't be read twice, and every <if> and
 * <foreach> naming it must see the same items (Scope::value())
 *
 * @internal
 */
final class TraversedItems
{
    /**
     * @var \WeakMap<\Traversable<mixed, mixed>, list<mixed>> items of each value already read
     */
    private \WeakMap $read;

    public function __construct()
    {
        $this->read = new \WeakMap();
    }

    /**
     * The items of values, in their order, whatever their keys: read the first time, as they
     * were then the next times
     *
     * @param \Traversable<mixed, mixed> $values
     *
     * @return list<mixed>
     */
    public function of(\Traversable $values): array
    {
        return $this->read[$values] ??= iterator_to_array($values, preserve_keys: false);
    }
}
