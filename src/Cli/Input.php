<?php

declare(strict_types=1);

namespace MiniPaviService\Cli;

use Symfony\Component\Console\Input\InputInterface;

/**
 * Typed arguments of the commands
 *
 * @internal
 */
final readonly class Input
{
    /**
     * The argument's value; '' if it isn't text
     */
    public static function string(InputInterface $input, string $argument): string
    {
        $value = $input->getArgument($argument);

        return \is_string($value) ? $value : '';
    }

    /**
     * The argument's values that are text
     *
     * @return list<string>
     */
    public static function strings(InputInterface $input, string $argument): array
    {
        $values = $input->getArgument($argument);

        return \is_array($values) ? array_values(array_filter($values, \is_string(...))) : [];
    }
}
