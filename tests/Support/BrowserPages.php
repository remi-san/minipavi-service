<?php

declare(strict_types=1);

namespace MiniPaviService\Tests\Support;

use DOMDocument;
use DOMElement;
use DOMXPath;
use MiniPaviService\Client\Html\HtmlRenderer;
use MiniPaviService\Minitel\Position;
use PHPUnit\Framework\Assert;

/**
 * A page of the HTML view, as the browser reads it: what the HtmlClient tests check is what
 * the user sees and posts back (the screen's text, the fields and where they are, the keys),
 * not how the markup is written
 */
final class BrowserPages
{
    /**
     * The nodes of the page, as the browser reads it, that the XPath query finds
     *
     * @return list<\DOMNode>
     */
    public static function nodes(string $html, string $query): array
    {
        $document = new DOMDocument();
        // HTML5 elements libxml doesn't know aren't errors
        $document->loadHTML($html, LIBXML_NOERROR);
        $nodes = (new DOMXPath($document))->query($query);
        if ($nodes === false) {
            Assert::fail("Invalid query: {$query}");
        }

        return iterator_to_array($nodes, preserve_keys: false);
    }

    /**
     * Text of each node the query finds (an attribute's value, an element's text)
     *
     * @return list<string>
     */
    public static function values(string $html, string $query): array
    {
        return array_map(static fn(\DOMNode $node) => $node->textContent, self::nodes($html, $query));
    }

    /**
     * The title of the page, in the browser
     */
    public static function title(string $html): string
    {
        return implode('', self::values($html, query: '//title'));
    }

    /**
     * The hidden values of a page, as the browser posts them back
     *
     * @return array<string, string>
     */
    public static function hiddenValues(string $html): array
    {
        $values = [];
        foreach (self::elements($html, query: '//form//input[@type="hidden"]') as $input) {
            $values[$input->getAttribute('name')] = $input->getAttribute('value');
        }

        return $values;
    }

    /**
     * Text the page shows: its screen's cells, without the fields over it
     */
    public static function shownText(string $html): string
    {
        return implode('', self::values($html, query: self::screen()));
    }

    /**
     * XPath of the screen: the element of class minitel, whatever its other classes
     */
    public static function screen(): string
    {
        return '//div[contains(concat(" ", normalize-space(@class), " "), " minitel ")]';
    }

    /**
     * XPath of the input fields, wherever they are on the page: what the form posts as the
     * content, in its order
     */
    public static function fieldInputs(): string
    {
        return '//input[@name="content[]"]';
    }

    /**
     * XPath of the input fields outside the screen
     */
    public static function fieldsOutsideTheScreen(): string
    {
        return (
            self::fieldInputs()
            . '[not(ancestor::div[contains(concat(" ", normalize-space(@class), " "), " minitel ")])]'
        );
    }

    /**
     * The input fields over the screen, in the form's order: what each shows, and the style
     * placing it. Every field of the form is one: in the screen, the container its style places
     * it against (a field elsewhere would be placed against the page, not over its cell)
     *
     * @return list<array{value: string, style: string}>
     */
    public static function fields(string $html): array
    {
        Assert::assertCount(0, self::nodes($html, query: self::fieldsOutsideTheScreen()));

        return array_map(
            static fn(DOMElement $input) => [
                'value' => $input->getAttribute('value'),
                'style' => $input->getAttribute('style'),
            ],
            self::elements($html, query: self::fieldInputs()),
        );
    }

    /**
     * Style placing a field over the screen
     */
    public static function place(Position $position, int $length): string
    {
        return (new HtmlRenderer(HtmlRenderer::MINITEL_FONT))->place($position, $length);
    }

    /**
     * The function keys' buttons, in the form's order. Every key of the form is one: an item of
     * the keys' grid, which lays them out by their CSS order and styles the disabled ones (a key
     * elsewhere would show in the form's order, without either)
     *
     * @return list<DOMElement>
     */
    public static function keys(string $html): array
    {
        $keys = '//form//button[@type="submit"][@name="key"]';
        Assert::assertCount(0, self::nodes(
            $html,
            query: $keys . '[not(parent::*[contains(concat(" ", normalize-space(@class), " "), " keys ")])]',
        ));

        return self::elements($html, query: $keys);
    }

    /**
     * The keys the user can press, in the order they are shown
     *
     * @return list<string>
     */
    public static function enabledKeys(string $html): array
    {
        return array_values(array_intersect(
            self::keysAsShown($html),
            array_map(
                static fn(DOMElement $button) => $button->getAttribute('value'),
                array_filter(self::keys($html), static fn(DOMElement $button) => !$button->hasAttribute('disabled')),
            ),
        ));
    }

    /**
     * The keys, in the order the grid shows them: by their CSS order
     *
     * @return list<string>
     */
    public static function keysAsShown(string $html): array
    {
        $shown = [];
        foreach (self::keys($html) as $button) {
            $order = self::declarations($button->getAttribute('style'))['order'] ?? Assert::fail('A key without order');
            $shown[(int) $order] = $button->getAttribute('value');
        }
        ksort($shown);

        return array_values($shown);
    }

    /**
     * The page's stylesheet
     */
    public static function stylesheet(string $html): string
    {
        return implode('', self::values($html, query: '//head/style'));
    }

    /**
     * The declarations of the stylesheet's rules, by selector (each of a list), then property
     *
     * @return array<string, array<string, string>>
     */
    public static function cssRules(string $html): array
    {
        $rules = [];
        preg_match_all('/([^{}]+)\{([^}]*)\}/', self::stylesheet($html), $rules, PREG_SET_ORDER);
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

    /**
     * @return list<DOMElement>
     */
    public static function elements(string $html, string $query): array
    {
        $elements = [];
        foreach (self::nodes($html, $query) as $node) {
            Assert::assertInstanceOf(DOMElement::class, $node);
            $elements[] = $node;
        }

        return $elements;
    }
}
