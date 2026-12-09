<?php

declare(strict_types=1);

namespace MiniPaviService\Tests\Support\Http;

use MiniPaviService\Controller\Parameters\NoParameters;
use MiniPaviService\Controller\Request;
use MiniPaviService\Controller\Response\DisplayPage;
use MiniPaviService\Core\Routing\RouterBuilder;
use MiniPaviService\Http\KernelBuilder;
use MiniPaviService\Message\MessagesXmlParser;
use MiniPaviService\Minitel\Position;
use MiniPaviService\Tests\Support\Service\CallbackController;
use MiniPaviService\Vdt\Vdt;

/**
 * The Kernel of a service whose home page shows HOME, as the KernelBuilder tests build it, and
 * what it sends
 */
final class HomeKernels
{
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
        $routes = new RouterBuilder('home');
        $routes->addRoute(
            'home',
            new CallbackController(
                NoParameters::class,
                static fn(Request $request) => new DisplayPage(Vdt::position(new Position(row: 1))->append(Vdt::text(
                    'HOME',
                ))),
            ),
        );
        $router = $routes->build();

        return KernelBuilder::for($router, (new MessagesXmlParser())->defaults());
    }

    /**
     * Output of the Kernel built for a GET of /Svc/ (or of path in it) with this query, by a
     * browser unless told, the script being /Svc/index.php: the request is set in the globals,
     * so a test calling it runs in a separate process. From the command line, PHP keeps the
     * status code, but sends no headers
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
    ): string {
        $_SERVER['REQUEST_METHOD'] = 'GET';
        $_SERVER['HTTP_USER_AGENT'] = $userAgent;
        $_SERVER['HTTP_HOST'] = 'example.org';
        $_SERVER['PHP_SELF'] = '/Svc/index.php';
        $_SERVER['REQUEST_URI'] = '/Svc/' . $path . ($query === '' ? '' : "?{$query}");
        $_SERVER['QUERY_STRING'] = $query;
        foreach ($server as $name => $value) {
            $_SERVER[$name] = $value;
        }
        $get = [];
        parse_str($query, $get);
        $_GET = $get;

        ob_start();
        try {
            $builder->build()->run();
        } finally {
            $output = (string) ob_get_clean();
        }

        return $output;
    }
}
