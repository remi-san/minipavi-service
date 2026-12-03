<?php

declare(strict_types=1);

namespace MiniPaviService\Text;

use MiniPaviService\InvalidValueException;

/**
 * The {{placeholders}} of a text, and the values of variables they name: {{name}}, or a dotted
 * path through arrays and public object properties ({{game.studio.city}}). Used by page templates
 * (Page\Template\Scope) and messages (Message\Messages).
 */
final readonly class Placeholders
{
    // A variable's name: a letter or _, then letters, digits or _
    private const NAME = '[A-Za-z_]\w*';

    // What a placeholder names: a variable, or a dotted path from one (name.field.subfield)
    private const PATH = self::NAME . '(?:\.\w+)*';

    // {{name}} or {{name.field.subfield}}, spaces allowed inside the braces
    public const PLACEHOLDER = '/\{\{\s*(' . self::PATH . ')\s*\}\}/';

    /**
     * @param array<string, mixed> $vars name => value (scalar, array, object with public
     *                                   properties, iterable)
     */
    public function __construct(
        private array $vars = [],
    ) {}

    /**
     * Checks every {{...}} of a text is a placeholder, for a text in which one that isn't
     * would be a mistake (a message's: substitute() would leave it as it is)
     *
     * @throws InvalidValueException naming the first that isn't (malformed())
     */
    public static function check(string $text): void
    {
        $malformed = self::malformed($text);
        if ($malformed !== null) {
            throw new InvalidValueException("{$malformed} is not a placeholder");
        }
    }

    /**
     * Whether name can be a variable's (e.g. the as of a <foreach>): user, but not user.name,
     * 1user, user-name or user followed by a newline (\z, where $ would allow one)
     */
    public static function isName(string $name): bool
    {
        return preg_match('/^' . self::NAME . '\z/', $name) === 1;
    }

    /**
     * Whether path is what a placeholder can name (e.g. the test of an <if>): a variable, or a
     * dotted path from one (user.name), as value() reads it
     */
    public static function isPath(string $path): bool
    {
        return preg_match('/^' . self::PATH . '\z/', $path) === 1;
    }

    /**
     * Text with its {{placeholders}} replaced by the values of the variables
     */
    public function substitute(string $text): string
    {
        $result = preg_replace_callback(
            self::PLACEHOLDER,
            function ($m) {
                $value = $this->value($m[1]);
                // As PHP writes them: true is '1', false and null ''
                if ($value === null || is_scalar($value) || $value instanceof \Stringable) {
                    return (string) $value;
                }
                throw new InvalidValueException("{{{$m[1]}}} is not text (" . get_debug_type($value) . ')');
            },
            $text,
        );
        if ($result === null) {
            throw new InvalidValueException('cannot replace the placeholders: ' . preg_last_error_msg());
        }

        return $result;
    }

    /**
     * Value of a variable, following dots through arrays and object properties (Member)
     */
    public function value(string $path): mixed
    {
        $names = explode('.', $path);
        $first = array_shift($names);
        if (!array_key_exists($first, $this->vars)) {
            throw new InvalidValueException("unknown variable {{{$path}}}");
        }
        $value = $this->vars[$first];
        foreach ($names as $name) {
            $value = Member::of($value, $name, $path);
        }
        return $value;
    }

    /**
     * The first {{...}} of a text that isn't a placeholder (e.g. {{1}}, {{user-name}}, or
     * {{user.}}), which substitute() leaves as it is; null if there is none
     */
    private static function malformed(string $text): ?string
    {
        $candidates = [];
        preg_match_all('/\{\{.*?\}\}/s', $text, $candidates);
        foreach ($candidates[0] as $candidate) {
            $match = [];
            if (preg_match(self::PLACEHOLDER, $candidate, $match) !== 1 || $match[0] !== $candidate) {
                return $candidate;
            }
        }

        return null;
    }
}
