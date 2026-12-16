<?php

declare(strict_types=1);

namespace MiniPaviService\Tests\Support\Service;

use MiniPaviService\Controller\ControllerState;
use MiniPaviService\Controller\Pagination\PageParameters;
use MiniPaviService\Controller\Parameters\NoParameters;
use MiniPaviService\Controller\Request;
use MiniPaviService\Controller\Response;
use MiniPaviService\Controller\Response\DisplayPage;
use MiniPaviService\Core\Routing\Router;
use MiniPaviService\Core\Routing\RouterBuilder;
use MiniPaviService\Vdt\Vdt;

/**
 * Routers the tests share: of one route, home, showing a page or responding as the test says,
 * and the routes of the context tests
 */
final class Routers
{
    /**
     * A router of one route, home, showing page to every request
     */
    public static function showing(Vdt $page): Router
    {
        return self::responding(static fn(Request $request) => new DisplayPage($page));
    }

    /**
     * A router of one route, home, responding to each request with what respond returns
     *
     * @param \Closure(Request<ControllerState, NoParameters>): Response<ControllerState> $respond
     */
    public static function responding(\Closure $respond): Router
    {
        return (new RouterBuilder('home'))
            ->addRoute('home', new CallbackController(NoParameters::class, $respond))
            ->build();
    }

    /**
     * The routes of the context tests, new connections starting at home. home: built-in
     * states, a page, its page showing what it was asked; search: states of its own, a page;
     * menu: nothing; origin: the route it was opened from; results: what was searched, and a
     * page; steps: states backed by numbers; 1, a route named by a number (a menu choice):
     * states backed by numbers; years: a parameter named by a number
     */
    public static function forContexts(): Router
    {
        $routes = new RouterBuilder('home');
        $routes->addRoute(
            'home',
            new CallbackController(
                PageParameters::class,
                /** @param Request<ControllerState, PageParameters> $request */
                static fn(Request $request) => new DisplayPage(Vdt::text(
                    'home '
                    . $request->state->value
                    . ' '
                    . $request->parameters->page
                    . ' '
                    . (string) $request->key?->value
                    . ' '
                    . $request->contentAsString()
                    . ' '
                    . $request->terminal->remoteAddr,
                )),
            ),
        );
        $routes->addRoute('search', new SearchController());
        $routes->addRoute(
            'menu',
            new CallbackController(
                NoParameters::class,
                static fn(Request $request) => new DisplayPage(new Vdt('menu')),
            ),
        );
        $routes->addRoute(
            'origin',
            new CallbackController(
                FromParameters::class,
                /** @param Request<ControllerState, FromParameters> $request */
                static fn(Request $request) => new DisplayPage(Vdt::text('from ' . $request->parameters->from)),
            ),
        );
        $routes->addRoute(
            'results',
            new CallbackController(
                QueryParameters::class,
                static fn(Request $request) => new DisplayPage(new Vdt('results')),
            ),
        );
        $routes->addRoute('steps', new StepController());
        $routes->addRoute('1', new StepController());
        $routes->addRoute(
            'years',
            new CallbackController(
                YearParameters::class,
                static fn(Request $request) => new DisplayPage(new Vdt('years')),
            ),
        );

        return $routes->build();
    }
}
