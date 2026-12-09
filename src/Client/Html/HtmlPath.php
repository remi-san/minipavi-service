<?php

declare(strict_types=1);

namespace MiniPaviService\Client\Html;

/**
 * Where the HTML client is, in the folder of the service's script: its pages (/web for a
 * service at its host's root), and their font. What the pages link to, and what the requests
 * for them are matched against (Http\Dispatch\AtHtmlPath), from this one rule.
 */
enum HtmlPath: string
{
    // The HTML view: its pages, each posted back where it is
    case Page = 'web';
    // The font of its pages (HtmlFont), whatever the font's file
    case Font = 'fonts/Minitel.ttf';

    /**
     * The URL of this path for the service at serviceUrl: in the folder of its script
     * (http://example.org/Svc/index.php: http://example.org/Svc/fonts/Minitel.ttf)
     *
     * @param string $serviceUrl URL of the service's script, without query
     */
    public function url(string $serviceUrl): string
    {
        // The script's name, the last part of its path, replaced
        $parts = explode('/', $serviceUrl);
        $parts[array_key_last($parts)] = $this->value;

        return implode('/', $parts);
    }

    /**
     * Whether url, a URL asked for (its query, if any, aside), is this path's (url())
     *
     * @param string $serviceUrl URL of the service's script, without query
     */
    public function isAt(string $url, string $serviceUrl): bool
    {
        return explode('?', $url)[0] === $this->url($serviceUrl);
    }
}
