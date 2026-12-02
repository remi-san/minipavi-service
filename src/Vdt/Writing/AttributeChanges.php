<?php

declare(strict_types=1);

namespace MiniPaviService\Vdt\Writing;

use MiniPaviService\Vdt\Screen\Attribute\Attribute;
use MiniPaviService\Vdt\Screen\Attributes;

/**
 * What the Writer sends to go from the character attributes the cursor has (current) to those
 * it writes with (target): the attributes of target that differ, the charset aside, which SI
 * and SO send before them (Attributes::withCharset()). Immutable.
 *
 * @internal
 */
final readonly class AttributeChanges
{
    public function __construct(
        public Attributes $current,
        public Attributes $target,
    ) {}

    /**
     * The attributes setting target where current ones are, after the charset: each of
     * target's (Attributes::settings()) that differs from current's once in target's charset
     * (which SI and SO set back: Attributes::withCharset()), in the order settings() gives them
     *
     * @return list<Attribute>
     */
    public function attributes(): array
    {
        $current = $this->current;
        if ($this->target->charset() !== $current->charset()) {
            $current = $current->withCharset($this->target->charset());
        }
        $was = $current->settings();
        $changes = [];
        foreach ($this->target->settings() as $i => $attribute) {
            if ($attribute->code() === $was[$i]->code()) {
                continue;
            }
            $changes[] = $attribute;
        }

        return $changes;
    }
}
