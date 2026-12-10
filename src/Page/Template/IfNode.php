<?php

declare(strict_types=1);

namespace MiniPaviService\Page\Template;

use MiniPaviService\InvalidValueException;
use MiniPaviService\Xml\XmlLocation;

/**
 * <if test="loop.last"> or <if test="!loop.last">: draws its children only if the
 * variable is set to something other than false, 0, an empty text or an empty list
 * (or, with "!", only if it is not)
 */
final readonly class IfNode implements Node
{
    /**
     * @param string $test variable to check
     * @param bool $negate true for test="!variable"
     * @param XmlLocation $location of the <if>, for its errors
     */
    public function __construct(
        private string $test,
        private bool $negate,
        private Nodes $children,
        private XmlLocation $location,
    ) {}

    public function elements(Scope $scope): array
    {
        try {
            $value = $scope->value($this->test);
        } catch (InvalidValueException $e) {
            throw new TemplateException($this->location->errorMessage('if', $e->getMessage()), previous: $e);
        }
        // PHP's truthiness, and a collection is true when it has elements (a Traversable, read
        // as the list of its items by Scope::value(), when it gives any)
        $true = $value instanceof \Countable
            ? \count($value) > 0
            : !\in_array($value, [null, false, 0, 0.0, '', '0', []], strict: true);
        if ($true === $this->negate) {
            return [];
        }

        return $this->children->elements($scope);
    }
}
