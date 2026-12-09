<?php

declare(strict_types=1);

namespace MiniPaviService\Tests\Support\Http;

/**
 * CSS as the browser reads it: a stylesheet's rules, a style's declarations (what
 * BrowserPages reads from the HTML view's stylesheet and style attributes)
 */
final class Css
{
    private function __construct() {}

    /**
     * The declarations of a stylesheet's rules, by selector (each of a list), then property
     *
     * @return array<string, array<string, string>>
     */
    public static function rules(string $stylesheet): array
    {
        $rules = [];
        preg_match_all('/([^{}]+)\{([^}]*)\}/', $stylesheet, $rules, PREG_SET_ORDER);
        $declarations = [];
        foreach ($rules as [, $selectors, $body]) {
            foreach (explode(',', $selectors) as $selector) {
                $declarations[trim($selector)] = self::declarations($body) + ($declarations[trim($selector)] ?? []);
            }
        }

        return $declarations;
    }

    /**
     * CSS declarations (a style attribute, a rule's body), by property
     *
     * @return array<string, string>
     */
    public static function declarations(string $css): array
    {
        $declarations = [];
        foreach (explode(';', $css) as $declaration) {
            if (!str_contains($declaration, ':')) {
                continue;
            }
            [$property, $value] = explode(':', $declaration, limit: 2);
            $declarations[trim($property)] = trim($value);
        }

        return $declarations;
    }
}
