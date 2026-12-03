<?php

declare(strict_types=1);

namespace MiniPaviService\Vdt\Writing;

use MiniPaviService\Minitel\Position;
use MiniPaviService\Vdt\Screen\Attributes;

/**
 * What OffsetWriter writes of a character the content draws: its position (not moved from
 * Move::asShown(), moved from Move::character()), bytes and attributes. Immutable.
 *
 * @internal
 */
final readonly class WrittenCharacter
{
    public function __construct(
        public Position $position,
        public string $bytes,
        public Attributes $attributes,
    ) {}
}
