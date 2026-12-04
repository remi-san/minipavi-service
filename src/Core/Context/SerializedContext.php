<?php

declare(strict_types=1);

namespace MiniPaviService\Core\Context;

/**
 * A context as ContextSerializer::serialize() wrote it, decoded (JSON: {"route": ..., "states":
 * {route: state}, "parameters": {route: {name: value}}}), its values read typed: one missing,
 * or of another type, isn't there. It may come from another version of the service. Immutable.
 *
 * @internal
 */
final readonly class SerializedContext
{
    /**
     * @param array<mixed> $context
     */
    private function __construct(
        private array $context,
    ) {}

    /**
     * @throws UnreadableContextException if it isn't a JSON object
     */
    public static function decode(string $serialized): self
    {
        try {
            $context = json_decode($serialized, associative: true, flags: JSON_THROW_ON_ERROR);
        } catch (\JsonException $e) {
            throw new UnreadableContextException('Cannot unserialize context: ' . $e->getMessage(), previous: $e);
        }
        if (!\is_array($context)) {
            throw new UnreadableContextException('Cannot unserialize context: not a JSON object');
        }

        return new self($context);
    }

    /**
     * The route the context is at; null without one
     */
    public function route(): ?string
    {
        $route = $this->context['route'] ?? null;

        return \is_string($route) ? $route : null;
    }

    /**
     * The routes it keeps a state or parameters of, by name
     *
     * @return array<int, string>
     */
    public function routes(): array
    {
        return array_filter(array_keys($this->states() + $this->parameters()), \is_string(...));
    }

    /**
     * The state kept for route, as the text of its value (an enum backed by an int is written
     * as a number); null without one
     */
    public function state(string $route): ?string
    {
        $state = $this->states()[$route] ?? null;

        return \is_string($state) || \is_int($state) ? (string) $state : null;
    }

    /**
     * The values of the parameters kept for route: those with a name
     *
     * @return array<string, mixed>
     */
    public function values(string $route): array
    {
        $parameters = $this->parameters()[$route] ?? null;
        $values = [];
        foreach (\is_array($parameters) ? $parameters : [] as $name => $value) {
            if (!\is_string($name)) {
                continue;
            }

            $values[$name] = $value;
        }

        return $values;
    }

    /**
     * @return array<mixed>
     */
    private function states(): array
    {
        $states = $this->context['states'] ?? null;

        return \is_array($states) ? $states : [];
    }

    /**
     * @return array<mixed>
     */
    private function parameters(): array
    {
        $parameters = $this->context['parameters'] ?? null;

        return \is_array($parameters) ? $parameters : [];
    }
}
