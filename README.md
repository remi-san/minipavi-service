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

From [Packagist](https://packagist.org/packages/remi-san/minipavi-service), at its `main`
branch (or a release, e.g. `^0.1`):

```json
{
    "require": { "remi-san/minipavi-service": "dev-main" }
}
```

To work on the framework and a service together, point the service at a local clone with a
`path` repository (Composer symlinks it into `vendor/`, so edits to the framework apply without
reinstalling), and don't commit it:

```json
{
    "repositories": [{ "type": "path", "url": "../minipavi-service" }]
}
```

The skeleton, [remi-san/minipavi-service-skeleton](https://github.com/remi-san/minipavi-service-skeleton), uses it this way.

## Documentation

For developers writing a service, in [`docs/`](docs/):

- [Writing a service](docs/service.md)
- [Controllers](docs/controllers.md)
- [Pages](docs/pages.md)
- [Messages](docs/messages.md)
- [Videotex content](docs/videotex.md)
- [Testing a service](docs/testing.md)
- [Errors and XML files](docs/errors.md)
- [Command line](docs/cli.md)

Working on the framework itself (its layers, checks and tests): [CONTRIBUTING.md](CONTRIBUTING.md).
