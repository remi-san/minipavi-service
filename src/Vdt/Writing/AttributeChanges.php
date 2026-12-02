<?php

declare(strict_types=1);

namespace MiniPaviService\Vdt\Writing;

use MiniPaviService\Vdt\Screen\Attribute\Attribute;
use MiniPaviService\Vdt\Screen\Attributes;

/**
 * What the Writer sends to go from attributes the cursor has (current) to those it writes with
 * (target), each list setting the same things in the same order (Attributes::settings(),
 * Zone::settings()): the attributes of target that differ. Immutable.
 *
 * @internal
 */
final readonly class AttributeChanges
{
    /**
     * @param list<Attribute> $current
     * @param list<Attribute> $target
     */
    public function __construct(
        public array $current,
        public array $target,
    ) {}

    /**
     * The changes from the character attributes current to target, after the charset: SI and
     * SO, sent before them, set current back in target's charset (Attributes::withCharset())
     */
    public static function ofCharacters(Attributes $current, Attributes $target): self
    {
        if ($target->charset() !== $current->charset()) {
            $current = $current->withCharset($target->charset());
        }

        return new self($current->settings(), $target->settings());
    }

    /**
     * Each of target's attributes that differs from current's at its place, in target's order
     *
     * @return list<Attribute>
     */
    public function attributes(): array
    {
        $changes = [];
        foreach ($this->target as $i => $attribute) {
            if ($attribute->code() === $this->current[$i]->code()) {
                continue;
            }
            $changes[] = $attribute;
        }

        return $changes;
    }
}
