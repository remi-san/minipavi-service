<?php

declare(strict_types=1);

namespace MiniPaviService\Tests\Support\Service;

use MiniPaviService\Controller\Parameters\Parameters;
use MiniPaviService\Controller\Parameters\Values;

/**
 * Parameters named by a number: a year, and what was chosen for it, named by the year
 */
final readonly class YearParameters implements Parameters
{
    public function __construct(
        public int $year = 0,
        public string $choice = '',
    ) {}

    public static function fromValues(Values $values): static
    {
        $year = $values->int('year');

        return new self($year, $values->string((string) $year));
    }

    public function toArray(): array
    {
        return ['year' => $this->year, (string) $this->year => $this->choice];
    }
}
