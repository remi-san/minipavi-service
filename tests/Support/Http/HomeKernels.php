<?php

declare(strict_types=1);

namespace MiniPaviService\Tests\Support\Http;

use MiniPaviService\Http\KernelBuilder;
use MiniPaviService\Message\MessagesXmlParser;
use MiniPaviService\Minitel\Position;
use MiniPaviService\Tests\Support\Service\Routers;
use MiniPaviService\Vdt\Vdt;
use Nyholm\Psr7\Factory\Psr17Factory;
use Nyholm\Psr7Server\ServerRequestCreator;
use Psr\Http\Message\ResponseInterface;

/**
 * The Kernel of a service whose home page shows HOME, as the KernelBuilder tests build it, and
 * what it sends
 */
final class HomeKernels
{
    /**
     * A key long enough not to be warned about (HmacContextSigner::MIN_KEY_LENGTH bytes)
     */
    public const CONTEXT_KEY = 'a-key-of-32-bytes-for-the-tests!';

    // The context of the home page, as the service sends it to a browser
    public const HOME_CONTEXT = '{"route":"home","states":{"home":"read-input"},"parameters":{"home":{}}}';

    /**
     * Builder of the Kernel, the service's URL taken from the request (example.org, as serve()
     * gives it), and nothing else given yet: no key signing the context
     */
    public static function builder(): KernelBuilder
    {
        return self::builderWithNothingGiven()->withServiceUrlFromRequest();
    }

    /**
     * Builder of the Kernel, with nothing given yet: neither the service's URL, nor a key
     * signing the context
     */
    public static function builderWithNothingGiven(): KernelBuilder
    {
        return KernelBuilder::for(
            Routers::showing(Vdt::position(new Position(row: 1))->append(Vdt::text('HOME'))),
            (new MessagesXmlParser())->defaults(),
        );
    }

    /**
     * Response of the Kernel built to a GET of /Svc/ (or of path in it) with this query, by a
     * browser unless told, the script being /Svc/index.php: the request the Kernel would create
     * from the globals of the web server, given to it (Kernel::handle())
     *
     * @param string $path asked for in /Svc/, e.g. fonts/Minitel.ttf
     * @param array<string, string> $server server parameters set over these (e.g. PATH_INFO)
     */
    public static function serve(
        KernelBuilder $builder,
        string $query,
        string $userAgent = 'Mozilla/5.0',
        string $path = '',
        array $server = [],
    ): ResponseInterface {
        $server = [
            'REQUEST_METHOD' => 'GET',
            'HTTP_USER_AGENT' => $userAgent,
            'HTTP_HOST' => 'example.org',
            'PHP_SELF' => '/Svc/index.php',
            'REQUEST_URI' => '/Svc/' . $path . ($query === '' ? '' : "?{$query}"),
            'QUERY_STRING' => $query,
            ...$server,
        ];
        $get = [];
        parse_str($query, $get);
        $psr17 = new Psr17Factory();
        $request = (new ServerRequestCreator($psr17, $psr17, $psr17, $psr17))->fromArrays(
            $server,
            ServerRequestCreator::getHeadersFromServer($server),
            get: $get,
        );

        return $builder->build()->handle($request);
    }
}
