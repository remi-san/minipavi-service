<?php

declare(strict_types=1);

namespace MiniPavi;

// Stands for the real MiniPaviCli (ludosevilla/minipavi-cli) in a test's own process, required
// before the real one is loaded: its send() writes part of its response, then fails. Not a .php
// file, so that Mago, reading the real one, doesn't take it for a second definition of it
final class MiniPaviCli
{
    public static function send(mixed ...$arguments): void
    {
        echo '{"version"';

        throw new \RuntimeException('MiniPaviCli::send() failed');
    }
}
