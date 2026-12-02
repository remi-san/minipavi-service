<?php

declare(strict_types=1);

namespace MiniPaviService\Vdt\Writing;

use MiniPaviService\Vdt\Screen\Attribute\Attribute;
use MiniPaviService\Vdt\Screen\Attributes;
use MiniPaviService\Vdt\Screen\Zone;

/**
 * The zone attributes the Writer sends to make the next space a delimiter starting zone, the
 * cursor in current, with these character attributes and nothing waiting. Immutable.
 *
 * @internal
 */
final readonly class DelimiterAttributes
{
    public function __construct(
        public Zone $current,
        public Attributes $attributes,
        public Zone $zone,
    ) {}

    /**
     * What of zone (Zone::settings()) differs from the zone a delimiter would start with
     * nothing waiting (Zone::delimited()): its background colour, masking and underlining, in
     * that order; the last, underlining, alone if nothing does, as one at least must wait
     *
     * @return list<Attribute>
     */
    public function attributes(): array
    {
        $settings = $this->zone->settings();
        $changes = (new AttributeChanges(
            $this->current->delimited($this->attributes)->settings(),
            $settings,
        ))->attributes();

        return $changes === [] ? \array_slice($settings, -1) : $changes;
    }
}
