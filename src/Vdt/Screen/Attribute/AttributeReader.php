<?php

declare(strict_types=1);

namespace MiniPaviService\Vdt\Screen\Attribute;

/**
 * Reads the Attribute ESC and a byte set: the one whose code they are, from the attribute
 * that byte belongs to (a case of the enums, or a colour of its range)
 */
final readonly class AttributeReader
{
    /**
     * The attribute ESC byte sets, or null if ESC byte is another sequence
     *
     * @param string $byte the byte after ESC
     */
    public static function read(string $byte): ?Attribute
    {
        return (
            CharacterSize::tryFrom($byte)
            ?? Blinking::tryFrom($byte)
            ?? Masking::tryFrom($byte)
            ?? Underlining::tryFrom($byte)
            ?? Inversion::tryFrom($byte)
            ?? TextColor::tryFromByte($byte)
            ?? BackgroundColor::tryFromByte($byte)
        );
    }
}
