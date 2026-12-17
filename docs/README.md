# Documentation

For developers writing a Minitel service with the framework. Read them in this order:

1. [Getting started](getting-started.md): the skeleton to start from, the concepts, how a
   request flows, and the namespaces a service uses.
2. [Writing a service](service.md): `public/index.php`, `KernelBuilder`, lazy controllers,
   the HTTP layer, the clients (MiniPavi, browser), the context and its secret, the emulator,
   `Service`, logging.
3. [Controllers](controllers.md): requests, responses, `AbstractController`, what the user
   types, pagination, typed state and parameters, keys.
4. [Pages](pages.md): the page XML format (static and template pages, elements, input and
   forms), the elements of a service, the XML Schema.
5. [Messages](messages.md): the texts shown on screen, and reading files.
6. [Videotex content](videotex.md): `Vdt`, moving content on the screen, the screen model.
7. [Testing a service](testing.md): `ServiceTester`.
8. [Errors and XML files](errors.md): the framework's errors, and the XML files of a service.
9. [Command line](cli.md): `lint`, `preview`, `vdt-offset`.

Working on the framework itself: see [CONTRIBUTING.md](https://github.com/remi-san/minipavi-service/blob/main/CONTRIBUTING.md).
