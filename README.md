# MiniPavi service framework

PHP framework for Minitel services behind a [MiniPavi](https://www.minipavi.fr/) gateway. It builds on the
official [`ludosevilla/minipavi-cli`](https://packagist.org/packages/ludosevilla/minipavi-cli).

- **Pages** described in XML: static, or templates with placeholders, loops and conditions
- **Controllers**, one per screen, each a small state machine returning **responses**
- A **router** and a **context** keeping each controller's state between requests
- A **service without I/O**: it responds to a `GatewayRequest` with a `GatewayResponse`, which
  `MiniPaviClient` reads from and sends to the gateway, through the static `MiniPaviCli`
- **`Vdt`**, to read Videotex content (e.g. pictures made with a Videotex editor) and move it on the screen

Requires PHP 8.2, with the extensions listed in `composer.json`'s `require` (`ext-*`, which
most PHP builds have).

## Installing

From [Packagist](https://packagist.org/packages/remi-san/minipavi-service), at its latest
release (Composer requires it as `^0.N`, e.g. `^0.3`):

```sh
composer require remi-san/minipavi-service
```

In 0.x, a new minor version (`0.N`) may bring breaking changes, a patch version only features
and fixes: `composer update` stays within the minor version required. To move to the next one,
read its [release notes](https://github.com/remi-san/minipavi-service/releases), which list
the breaking changes first, then require it (`composer require remi-san/minipavi-service:^0.4`).

To work on the framework and a service together, point the service at a local clone with a
`path` repository (Composer symlinks it into `vendor/`, so edits to the framework apply without
reinstalling), requiring the clone's branch (`dev-main`: a release's `^0.N` doesn't match it),
and don't commit either:

```json
{
    "require": { "remi-san/minipavi-service": "dev-main" },
    "repositories": [{ "type": "path", "url": "../minipavi-service" }]
}
```

A service run in Docker, as the skeleton's, needs the clone copied or mounted too: see the skeleton's
[Working on the framework and the service together](https://github.com/remi-san/minipavi-service-skeleton/blob/main/docs/checks.md#working-on-the-framework-and-the-service-together).

## Starting a service

The quickest way is to start from the skeleton,
[remi-san/minipavi-service-skeleton](https://github.com/remi-san/minipavi-service-skeleton): a
home page, its controller, messages, container and functional test, ready to run on a local
MiniPavi stack (its README says how).

```sh
composer create-project remi-san/minipavi-service-skeleton MyService --stability=dev
```

A screen is a page, described in XML ([Pages](docs/pages.md)):

```xml
<page type="static">
  <text row="1" bg="blue" fill="yes"> MON SERVICE</text>
  <line row="2"/>
  <text row="20" col="2">Votre choix :</text>
  <input row="20" col="16" length="2"/>
  <key row="20" col="34">Envoi</key>
  <endkey/>
</page>
```

and a controller, showing it and handling the keys ([Controllers](docs/controllers.md)):

```php
/** @extends AbstractController<NoParameters> */
final class HomeController extends AbstractController
{
    public const NAME = 'home';

    public function __construct(private Page $page) {}

    public function parametersType(): ParametersType
    {
        return ParametersType::none();
    }

    // Shows the screen
    protected function onDisplay(Request $request): Response
    {
        return RunCommand::readInput($this->page->display($request->terminal), $this->page->inputCommand());
    }

    // Handles the key pressed and what was typed
    protected function onReadInput(Request $request): Response
    {
        return RunCommand::readInput(Vdt::line0('Choix inconnu'), $this->page->inputCommand());
    }
}
```

`public/index.php` routes to it, and runs the service ([Writing a service](docs/service.md)).

## Documentation

[`docs/`](docs/README.md), for developers writing a service, in reading order:

- [Getting started](docs/getting-started.md): the skeleton, the concepts, how a request flows
- [Writing a service](docs/service.md): `public/index.php`, `KernelBuilder`, the clients, the
  context and its secret, `Service`
- [Controllers](docs/controllers.md): requests, responses, states and parameters, pagination
- [Pages](docs/pages.md): the page XML format, the elements of a service, the XML Schema
- [Messages](docs/messages.md): the texts shown on screen, and reading files
- [Videotex content](docs/videotex.md): `Vdt`, moving content on the screen
- [Testing a service](docs/testing.md): `ServiceTester`
- [Errors and XML files](docs/errors.md)
- [Command line](docs/cli.md): `lint`, `preview`, `vdt-offset`

Working on the framework itself (its layers, checks and tests): [CONTRIBUTING.md](https://github.com/remi-san/minipavi-service/blob/main/CONTRIBUTING.md).

Reporting a vulnerability, privately: [SECURITY.md](https://github.com/remi-san/minipavi-service/blob/main/SECURITY.md).

## License

Copyright (C) 2026 Rémi San and contributors

minipavi-service is free software: you can redistribute it and/or modify it under the terms of
the GNU General Public License as published by the Free Software Foundation, either version 3
of the License, or (at your option) any later version.

minipavi-service is distributed in the hope that it will be useful, but WITHOUT ANY WARRANTY;
without even the implied warranty of MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See
the GNU General Public License for more details.

You should have received a copy of the GNU General Public License along with minipavi-service
(GPL-3.0-or-later: see [LICENSE](LICENSE)). If not, see <https://www.gnu.org/licenses/>.

The Minitel font in `resources/fonts/` keeps its own license,
CC0 1.0 Universal ([resources/fonts/LICENSE](resources/fonts/LICENSE)).
