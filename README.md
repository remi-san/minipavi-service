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

The code (namespace `MiniPaviService`, in `src/`) is organized by layer, each using only those
below it (`mago guard` checks it, with the rules in `mago.toml`). At the bottom, the helpers
(`Text\`, `Io\`, `Xml\`, `InvalidValueException`), then `Minitel\` (the terminal),
then `Vdt\` (Videotex), then `Gateway\` (the requests, responses and commands); `Message\`
beside them. Above them, `Page\` → `Controller\` → `Core\` (the runtime) → `Http\` (the
entry point), which also uses `Client\` (the clients, on `Gateway\`). `Cli\` (on `Page\`)
and `Testing\` (on `Http\`) sit on top. Some layers are layered inside too: `Page\`, `Core\`
(`Routing\` → `Context\` → the rest), `Gateway\` (`Command\` → the rest) and `Client\` (the
interfaces → `Html\` and `MiniPavi\`, which don't use each other).

| Namespace | Holds |
|---|---|
| `MiniPaviService` | the `Controller` and `Page` interfaces, the `MiniPaviServiceException` every error of the framework implements (see [Errors](#errors)), and the `InvalidValueException` of a value the framework can't take (e.g. a `Position` off the screen) |
| `Core\` | the runtime: `Service` and its `Sessions`, `RequestFlow`, `RequestServer`; in `Routing\`, the `Router` (built by `RouterBuilder`), its `Route`s and the `RouteContext` each keeps, `UnknownRouteException`; in `Context\`, the user's `Context`, its `KeptRoute`s and its `ContextSerializer`, which signs it with a `Signing\ContextSigner` (`HmacContextSigner`, `UnsignedContext`), and the `UnreadableContextException`, `Signing\ForgedContextException` and `Signing\ExpiredContextException` of a context it can't restore, each a `RefusedContextException` (a `Gateway\RefusedRequestException`); `Signing\SystemClock`, the PSR-20 clock `HmacContextSigner` reads the time from |
| `Controller\` | `AbstractController`, `Request`, `Response` and the response types, `Flow`, the states (`State`, `ControllerState`) |
| `Controller\Parameters\` | what a controller keeps: `Parameters`, `NoParameters`, their `ParametersType` (what `Controller::parametersType()` returns), and the raw `Values` they are read from |
| `Controller\Pagination\` | `PaginatedController`, the `PaginatedList` it shows, the `OtherKeys` handling the keys it doesn't (`StayOnPage`), and its `ShownPage`, `Paginator`, `PageParameters`, `OpeningPage` |
| `Page\` | static and template pages, their display elements, and the page XML parser; inside it, layered too: `Display\` (what is drawn) → `Building\` (what building one needs: the `ElementBuilder` of a display element, the `AttributeValues` it reads, the `Placement` it is told, the `PlacementRule` of where it may be, the `PageXmlException` it throws) → `Template\` (a template's nodes) → `Parser\` (reading the XML files into them) |
| `Message\` | the messages shown on screen: `Message`, `FrameworkMessage`, `Messages` and their XML parser |
| `Xml\` | reading an XML file, its errors with their file and line: `XmlDocument` and its `XmlException` (see [XML files of a service](#xml-files-of-a-service)) |
| `Minitel\` | the user's terminal: `Terminal`, the `Key` a request comes with (its `FunctionKey`s, or a `ConnectionCode`) and the `KeyHandler` it tells what happened, its settings (`Keyboard`, `LocalEcho`, `Scroll`), its `ScreenSize` and `Color`s, the `InputField` and the `InputForm` (of `FormField`s) where the user types, each a `PageInput` checking its prefill (a field masked by a `Mask`; the cursor and the character of the empty cells, an `InputDisplay`: a dot by default, a space for blank cells; the gateway writes it and a mask as they are, so `RawCharacter` checks each is one character from space to ~), and the `InputValues` typed or prefilled |
| `Vdt\` | Videotex: the content and its codes (`Vdt`, `Videotex`, `G2`), its clear screens (`ClearScreens`), moving it (`Offset`), and writing it again compactly (`Compactor`); in `Playing\`, playing it on a simulated screen (`Parser` and its `Token`s in `Playing\Token\`, `Player`, `Pen`, `ScreenListener`); in `Writing\`, writing it again (`Writer`, `OffsetWriter`); in `Screen\`, the Minitel screen it draws (`Screen`, `Cell`) |
| `Gateway\` | the requests and responses the service handles (`GatewayRequest`, `GatewayResponse`), what responds to them (`Responder`, which `Core\Service` is), and, in `Command\`, the commands a response sends (`Command`: the `WaitForKeyCommand` waiting for a key, the `ReadingCommand`s reading what the user types, `InputCommand` for a field and `FormCommand` for a form, both `PrefilledCommand`s, the `ServiceCallCommand` calling a service, with its `CallMode`) and the `CommandSender` a client sends them with |
| `Client\` | the clients, translating between HTTP and the service's values (`Client`, `ClientExchange`): in `MiniPavi\`, `MiniPaviClient` for the MiniPavi gateway (through `MiniPaviCliGateway`); in `Html\`, `HtmlClient` for a browser (`/web`, with its page, `HtmlForm`, sealing what it posts back to its context with a `PageSeal`, signed by a `PageSigner`, the `RefusedPageException` of a page it refuses, and the screen drawn in HTML, `HtmlRenderer`) |
| `Http\` | the entry point for the web server, on PSR-7 / PSR-15: `Kernel` (running the request of the globals, or handling one it is given; built by `KernelBuilder`, which also builds the `WiredService` it runs, to run it without HTTP, as `ServiceTester` does; its loggers combined by `CombinedLogger`), `ResponseEmitter` (with its `HeaderSender`), `ServiceRunner` (and `ServiceClient`, a client with the requests it is for, wired once the context's signer is chosen by a `ClientWiring`: `GivenClient`, or `WebClientWiring`, the browsers', signing its pages with a `ContextPageSigner`, giving the `Dispatcher` the case running a `ServiceRunner` through it); in `Dispatch\`, who handles the request (`Dispatcher`, `ConditionalRequestHandler`, `RequestMatcher`s); in `Url\`, the request's URLs (`RequestUrl`, their scheme and host from an `Origin`: `ServiceUrl` or `RequestOrigin`; `UrlAttribute`, `WithUrls`); in `Emulator\`, the emulator browsers are sent to (`EmulatorConfig`, `EmulatorRedirect`) |
| `Testing\` | `ServiceTester`, functional tests of a service, for tests only (needs PHPUnit, in the service's `require-dev`), and the `ErrorRecorder` it records the service's errors with |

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

## Writing a service

`public/index.php` builds the pages and controllers, and hands them to the service:

```php
use Monolog\Handler\ErrorLogHandler;
use Monolog\Logger;
use MiniPaviService\Core\Routing\RouterBuilder;
use MiniPaviService\Http\Emulator\EmulatorConfig;
use MiniPaviService\Http\KernelBuilder;
use MiniPaviService\Message\MessagesXmlParser;
use MiniPaviService\Page\Parser\PageXmlParser;

require __DIR__.'/../vendor/autoload.php';

// The framework's messages; a service usually reads its own over them (see Messages)
$messages = (new MessagesXmlParser())->defaults();

// New connections start at the default route; build() fails if it isn't one of the routes
$router = (new RouterBuilder(HomeController::NAME))
    ->addRoute(HomeController::NAME, new HomeController((new PageXmlParser($messages))->parseFile(__DIR__.'/../config/pages/home.xml')))
    ->build();

// The environment is read here (or in the container): the framework doesn't read it itself
KernelBuilder::for($router, $messages)
    ->withLogger(new Logger('my-service', [new ErrorLogHandler()]))   // Monolog
    ->withContextKey(getenv('CONTEXT_SECRET') ?: '')   // build() throws without a key
    ->withServiceUrl(getenv('SERVICE_URL') ?: '')   // build() throws without it
    ->withEmulator(EmulatorConfig::fromValues(getenv('EMULATOR_URL') ?: null, getenv('GATEWAY_URL') ?: null, getenv('SERVICES_INTERNAL_HOST') ?: null))
    ->build()
    ->run();
```

- **`Http\KernelBuilder`** builds the `Kernel` with the framework's wiring, described below:
  a `Service` for the router and messages, run through its clients (`ServiceClient`s, each a
  client with the requests it is for): the gateway's requests with `MiniPaviClient`
  (`ServiceClient::gateway()`), browsers asking for `/web` (next to the script) with `HtmlClient`
  (`ServiceClient::web()`, which also serves the font of its pages at its own URL); the others are sent to the emulator (`EmulatorRedirect`); the URLs are computed by `WithUrls`, the request created with
  `nyholm/psr7-server`. It is immutable: each `with...()` gives a builder changing one thing.
  The context has no default: `build()` throws a `\LogicException` unless the service gives
  one of these two (the last one given is used):
  - `withContextKey()`: the key signing the context (`HmacContextSigner`); `''` is no key;
  - `withUnsignedContext()`: the context isn't signed, and a warning is logged on each
    request. A user can then forge it (go to any route's state, with any parameters): for
    local development.

  Nor has the service's URL, the scheme and host of the URLs it gives (see `WithUrls`
  below): `build()` throws a `\LogicException` unless the service gives one of these two (the
  last one given is used):
  - `withServiceUrl()`: the service's public URL (`ServiceUrl`, `SERVICE_URL`); `''` is no
    URL;
  - `withServiceUrlFromRequest()`: the scheme and host are taken from each request
    (`RequestOrigin`), with the reverse proxies whose `X-Forwarded-Proto` is believed
    (`TRUSTED_PROXIES`), and a warning is logged on each request (to set `SERVICE_URL`). The
    host is then the request's `Host` header, which any client can set: for local
    development, where the gateway and browsers reach the service at different hosts.

  What else a service doesn't give has a default:
  - `withLogger()`: a logger where every part logs (default: nowhere); each logger given
    receives everything, in the order they are given (e.g. a file and an alert);
  - `withEmulator()`: where browsers are sent (default: the minipavi.fr emulator and gateway);
  - `withHandler()`: a `ConditionalRequestHandler` of the service (e.g. an API, a health
    check), tried before the clients, in the order they are added;
  - `withClient()`: a `ServiceClient` the service is run through (default: the framework's,
    named `gateway` and `web`), tried after them in the order they are added; one named like
    a client already given replaces it, in its place (e.g. another gateway client), with the
    resources its pages load (`ServiceClient`'s last argument, `ConditionalRequestHandler`s
    tried before it: `web`'s font). Its client is wired once the signer of the context is
    chosen (`ClientWiring`), so that it can sign what it hands the user with it, as
    `ServiceClient::web()` does: a client that doesn't is given as it is, in a `GivenClient`
    (`new ServiceClient('api', $matcher, new GivenClient($client))`);
  - `withContextLifetime()`: the seconds a signed context is valid for (default: 4 hours,
    `HmacContextSigner::LIFETIME`, see below); under a second or over a year
    (`HmacContextSigner::MAX_LIFETIME`, 366 days), with a key, makes `build()` throw an
    `InvalidValueException`;
  - `withMaxPageChanges()`: the page changes allowed in one request (default: 10, see below;
    0 forbids them; a negative number makes `build()` throw an `InvalidValueException`);
  - `withFont()`: the TrueType font of the HTML client's screen (default: the framework's
    Minitel font, `HtmlFont::MINITEL_FONT`): it replaces the `web` client with
    `ServiceClient::web()` with this font, served at the same URL; a file that can't be read throws an
    `InvalidValueException` there, rather than on each browser's request.

  `buildService()` gives the `Service` the `Kernel` runs, wired the same way, and the
  `ContextSerializer` of its contexts (a `WiredService`), to run it without HTTP (e.g. a
  functional test, as `ServiceTester` does, or a worker): it needs no URL of the service, and
  throws like `build()` without a key nor `withUnsignedContext()`. `build()` is built on it.

  A service needing another wiring builds the `Kernel` itself, from the classes below.

- **Lazy controllers:** a service with many screens shouldn't build every controller, and parse
  every page, on each request. With a dependency injection container such as PHP-DI, define
  the controllers as lazy: the router gets proxies, and a controller is only built when its
  route runs (PHP 8.4's native lazy objects, which keep controllers `final`). See the
  `config/container.php` of [the skeleton](https://github.com/remi-san/minipavi-service-skeleton):

  ```php
  $container = (new ContainerBuilder())->addDefinitions([
      'page.home' => factory([PageXmlParser::class, 'parseFile'])->parameter('file', "$config/pages/home.xml"),
      'controller.home' => create(HomeController::class)->constructor(get('page.home'))->lazy(),
      RouterBuilder::class => create()
          ->constructor(HomeController::NAME)
          ->method('addRoute', HomeController::NAME, get('controller.home')),
      Router::class => factory([RouterBuilder::class, 'build']),
  ])->build();
  $router = $container->get(Router::class);
  ```

- **`Kernel`** is what `public/index.php` runs (`run()`), and where the globals are read: it
  creates the PSR-7 request from the globals with the creator it is given (e.g.
  `nyholm/psr7-server`'s `ServerRequestCreator`, with `nyholm/psr7`'s PSR-17 factories), has
  its handler (PSR-15) handle it, and sends the response with **`ResponseEmitter`** (its status,
  headers and body): every response, the gateway's included. It is a PSR-15 handler itself:
  `handle()` gives the response to a request it is given, without sending it (e.g. for a
  runtime giving it each request, or a test). The emitter sends the status and the headers
  through a **`HeaderSender`**, which also says whether output started (after which they can't
  be sent, and the emitter throws): `PhpHeaderSender` (PHP's `http_response_code()`,
  `header()` and `headers_sent()`) by default. No other class reads `$_SERVER`, the
  environment or the request's body, but `MiniPaviCliGateway`, whose `MiniPaviCli::start()`
  reads the gateway's request from the globals itself (below), nor sends a status or headers
  (but `PhpHeaderSender`) or writes output (what `MiniPaviCli` writes for the gateway is
  captured, below).
- **`WithUrls`** computes the service's URLs for the request once, with **`RequestUrl`**, and
  passes it on with them in its attributes (**`UrlAttribute`**): `Service`, the script (without the path after it, `PATH_INFO`, which `PHP_SELF` ends with
  under PHP's built-in server), given to the gateway as the next URL to call, and the folder
  of the HTML client's paths (`HtmlPath`) (the client keeps it with the request it reads), and
  `Current`, the URL asked for, where the emulator sends browsers back. `RequestUrl` takes
  their scheme and host from an **`Origin`**, given explicitly (read from the environment in
  the service's container), which `KernelBuilder` requires (above):
  - **`ServiceUrl`**, `SERVICE_URL` (e.g. `https://minitel.example.org`): the scheme and host
    of the service, whatever the request says. A value that isn't a scheme (`http` or
    `https`) and a host, with a port or not, is refused;
  - **`RequestOrigin`**, for local development: the request's, the host from its `Host` header,
    which any client can set to another host (so that the gateway is sent elsewhere). It
    takes https when the request came over TLS (`HTTPS`, port 443), or with
    `X-Forwarded-Proto: https` from one of the `TRUSTED_PROXIES` (e.g.
    `10.0.0.1, 172.16.0.0/12`), the reverse proxies terminating TLS. From anyone else, the
    header is ignored. A proxy connecting over IPv4 to a server listening on IPv4 and IPv6,
    which gives its address as IPv4-mapped (`::ffff:10.0.0.1`), is matched by its IPv4
    address.
- **`Dispatch\Dispatcher`** decides who the HTTP request is for: the first of its
  **`ConditionalRequestHandler`**s matching the request (a list, tried in its order), or else
  its fallback. A `ConditionalRequestHandler` is
  a PSR-15 handler with a name and a condition (`RequestMatcher`); the framework's matchers are
  `FromMiniPaviGateway` (`User-Agent` with `MiniPAVI`), `QueryParameterEquals` (e.g.
  `api=true`, that value only) and `AtHtmlPath` (a path of the HTML client, `HtmlPath`, in the
  folder of the service's script, whatever the query). The services send the gateway's requests
  to a `ServiceRunner` with `MiniPaviClient`, browsers asking for **`/web`** (`HtmlPath::Page`:
  `/web` for a service at its host's root, `/<code>/web` behind the stack's prefix) to one with
  `HtmlClient`, its font (`HtmlPath::Font`) to `HtmlFont`, and other
  browsers to the fallback, `EmulatorRedirect`. A service adds its own (e.g. an API, a health
  check) with its own matchers. The `Dispatcher` logs the handler of each request, at debug
  level.
- **`ServiceRunner`** runs the service for an HTTP request, through a client
  (`Client\Client`) translating between HTTP and the service's values: the
  client reads the HTTP request into a **`Client\ClientExchange`** (`exchange()`), whose
  `request()` the service responds to, and whose `respond()` turns the `GatewayResponse` into the
  HTTP response; `respond()` is given the service too (a `Gateway\Responder`, which `Service`
  is), for a client calling it again where it does what the gateway would (`HtmlClient`, a call
  to the service at once). What the client needs to respond, besides what the service gets (the service's
  URL, the page `HtmlClient`'s browser showed), stays in the exchange. A request that can't be
  read gets an error as its response (see `Service`), through the client's `unreadable()` exchange;
  nothing to respond to (a disconnection, a background call of the
  gateway) is a `204`, and a
  response the client can't give (or an `unreadable()` exchange it can't give) a `500` (logged
  as critical).
  **The context is signed** on its way through the gateway (or the browser), so that the user
  can't change it: anyone could otherwise send another route, or other parameters.
  `Service` takes its **`Core\Context\ContextSerializer`** (`KernelBuilder` gives it), which signs the
  context of each response and checks the one of each request it reads with a
  **`Core\Context\Signing\ContextSigner`** (that of a connection, a disconnection or a
  background call isn't read, so it isn't checked). **`HmacContextSigner`** signs it, with its
  expiry, with an HMAC-SHA256 of a secret key (`<signature>.<expiry>.<context>`, the expiry in
  seconds since the Unix epoch, the time read from a PSR-20 clock: `SystemClock` in
  `KernelBuilder`), **`UnsignedContext`** doesn't. A context the signer didn't sign
  (`ForgedContextException`), or one past its expiry (`ExpiredContextException`), is
  responded to as one that can't be read (`UnreadableContextException`: not a JSON object),
  with the error response of `Service` (below), `FrameworkMessage::Error` on line 0, but
  logged as a warning (`Request refused`), not as an error: anyone can send one, so it isn't
  an error of the service (the three are `Core\Context\RefusedContextException`s, each a
  `Gateway\RefusedRequestException`, as is a page the web client refuses, below). Each
  response signs its context again, expiring its lifetime later
  (`HmacContextSigner::LIFETIME`, 4 hours, or `KernelBuilder::withContextLifetime()`): the
  lifetime bounds the time between two keys of a session, not its length. The gateway
  disconnects an idle Minitel long before (MiniPavi's inactivity timeout, 600 s on the local
  stack); a browser has no such timeout, and 4 hours lets a page left open for a meeting or a
  meal still respond, while a context taken from a session can't be sent again the next day.
  An unsigned context doesn't expire.
  Keep the key out of the repository: the services read it from the environment,
  **`CONTEXT_SECRET`** (`openssl rand -base64 32`); `KernelBuilder::build()` refuses to run
  without it, unless the service says the context isn't signed (`withUnsignedContext()`).
  **Give each service its own key**: what is signed is the context alone, so two services
  signing with the same key accept each other's contexts (one of the first sent back to the
  second is restored, typed by its routes). The framework doesn't mix the service's name or
  URL into the signature: a name each service would have to give is as much configuration as
  a key of its own, and protects no more, and the URL isn't known where the service is built
  without HTTP (`buildService()`), nor fixed when taken from each request.
  Changing the key makes the contexts of sessions in progress forged: the next function key of
  their users gets the error response, and the one after it runs the default route; so does
  updating from a version of the framework signing another format (before the expiry was
  signed). A serializer without signer (`new ContextSerializer($router)`) doesn't sign it
  (`UnsignedContext`).
  **What signing doesn't do**: it stops a user from changing the context, not from sending
  one the service signed again within its lifetime, nor from reading it. Anyone who has a
  signed context (in the browser's hidden `context` field, or posted to the service as the
  gateway does) can send it back until it expires, from any session, and a user can send back
  an older context of their own session, undoing what a controller kept since. It isn't
  encrypted either: its routes, states and parameters can be read. The context is for navigation state only (where the user is, the
  page of a list, a search): anything a user mustn't undo or see (authentication, payment,
  quotas) belongs in the service's own storage. Two clients:
  - **`MiniPaviClient`** (in `Client\MiniPavi\`), for the MiniPavi gateway, through a **`MiniPaviGateway`**, which
    reads the gateway's request (background calls included, which the service doesn't respond
    to) and sends it the response: its exchange and the commands it sends go through it.
    `KernelBuilder` gives it **`MiniPaviCliGateway`**, which does both through `MiniPaviCli`
    used unchanged: `MiniPaviCli` reads the request itself, and writes the response itself,
    captured as the body of the HTTP response. It reads the request from PHP's globals (the
    body from `php://input`, the `User-Agent` from `$_SERVER`), not from the PSR-7 request
    `Client::exchange()` is given, which it can't be given: what a handler or middleware
    changes in that request isn't what the service sees from the gateway. It is the only
    class calling `MiniPaviCli`. A test can give the client a gateway of its own, which
    implements `read()` and a method sending the response for each command: `waitForKey()`,
    `readInput()` (with the `InputCommand`), `readForm()` (with the `FormCommand`, sent as
    MiniPavi's `InputForm`) and `callService()` (with the `ServiceCallCommand`);
  - **`HtmlClient`** (in `Client\Html\`), for a browser: it shows the service's screen as an HTML page
    (`HtmlRenderer`), and lets the user navigate it as on a Minitel. It is at `web` in the folder of
    the service's script (`/web`, `HtmlPath::Page`), whatever its query. The first request is a
    connection, at the default route, as the gateway's. The page is a form posting back to its URL
    (`/web`, its query kept),
    which `HtmlForm` renders and reads back (`PostedForm`), `HtmlClient` turning it into
    a `GatewayRequest`, and a response into the page:
    - the response's **input** over the screen (an `HtmlInput`, which `HtmlCommandRenderer`
      makes of its command): the `InputField` of an `InputCommand` (a text field, or a
      message of several lines), one input per line, or the fields of a `FormCommand`'s
      form, one input per field in their order, each at its position and size, a masked one
      as a password input, hiding what is drawn under it (the gateway draws a field over
      it);
    - the 8 **function keys** under the screen, in the Minitel's 2 × 4 layout, those the
      input doesn't accept (`validwith`, and Sommaire for a form) disabled; Enter in a field
      presses Envoi;
    - hidden, the context of the response (or, for a response without one, the context
      before it, which the gateway keeps then: `HtmlPageState::after()`), its input (as
      JSON, `HtmlInputJson`, signed: see below), and the
      **screen so far**: a response drawing part of the
      screen (e.g. "Dernière page" on line 0) is drawn over it, as on a Minitel. It is written
      again from what it shows (`Compactor`): each character still shown once, then the
      cursor as the Minitel is left (its position, its attributes, its character set, the
      zone attributes waiting; its visibility, which the view doesn't show, and its
      scrolling, which it does: a page with `scroll="on"` scrolls in the view as on a
      Minitel), and the last character drawn, which a REP repeats; so a service updating a
      field at each key without clearing the screen posts back a screen of the same size at
      each key, in roll mode too (see `Compactor` below). The page's screen, input
      and context come back with the key as the client's state (`HtmlPageState`). A browser
      can post anything there, so each is read up to 32 KB (`HtmlForm::MAX_POSTED_BYTES`,
      `PostedBound`): the screen's Videotex (its base64 isn't decoded beyond that of 32 KB),
      the input's JSON, and the lines typed all together, which are also no more than an
      input has (30, a form's fields at most, `InputForm::MAX_FIELDS`). The screen is bounded
      by what it draws too, as it is played again to draw the next page: no more than 32,768
      cells (`HtmlForm::MAX_POSTED_CELLS`, `DrawingLimit`), each character, repetition of a
      REP and space of a CAN counted, as a REP draws up to 63 characters and a CAN up to 40
      spaces in 2 bytes; text of 32 KB is read. A real page posts far less: about a
      screen's worth, as it is written again. In roll mode, a screen showing half a tall
      character a scroll split is written with the scrolls between its characters: a few
      bytes a scrolled row in use, but a screen contrived to scroll before each of its
      characters can take about 32 KB, and so be refused.

    **What the browser posts is held to the input the service asked for**, as the gateway
    holds what a Minitel sends (MiniPavi 1.6.1, `MiniPavi::receiveFromUser()`): a controller
    gets through the web client what it could get through the gateway, whatever the browser
    posts (the page's `maxlength` and disabled keys are only the browser's). The key must be
    one the input is validated with (its `validwith`, and Sommaire for a form); the lines are
    one per field of the input (an empty one for a field without), those past the last field
    left out, each UTF-8 (anything else replaced), without control characters, and cut to
    its field's length in characters (`HtmlInput::typed()`). So that the browser can't change
    that input, the page posts it back **signed** with the service's context signer
    (`PageSigner`, `ContextPageSigner`: with its key and lifetime,
    `<signature>.<expiry>.page:<hash>.<input>`, the prefix keeping a value of the page from
    being taken as a context, and a context from being taken as one), and the lines kept
    without an input (below) too. Each is **sealed to the page's context** (`PageSeal`: the
    `<hash>`, SHA-256 of the context posted with it): the context picks the route, so the
    controller reading the input, and another page's input (or its empty one, which would let
    any key through) posted with this page's context is refused. With `withUnsignedContext()`,
    they aren't signed, and the browser can change them, as it can change the context.

    A page posting back a value over these bounds, a key its input isn't validated with, or
    an input or lines kept that the service didn't sign (or past their lifetime), or sealed to
    another context, is refused (`RefusedPageException`, or a `RefusedContextException` for a
    signature): anyone can post
    one, so it is logged as a warning (`Request refused`), not as an error, and gets a blank
    page with `FrameworkMessage::Error` on line 0; its next key starts again at the default
    route.

    **What was typed** stays, as the gateway keeps it: it empties the lines typed in an input
    only for a new input command, and sends them again with each key until then. So a page
    without input (after a response waiting for a key, or a call past the limit) posts back,
    hidden and signed, the lines typed in the last input, as they were held to it, which go
    with its keys and its calls at once (`HtmlPageState::$lines`): those of a masked field too, in clear in the page, as the
    gateway sends them with each key. And it still shows that input as the Minitel does, as it was
    typed in (each field's empty cells' character; then its text, or its mask), under what the
    responses drew since (`HtmlInput::drawn()`).

    A response **calling this service at once** (a `ServiceCallCommand` to the service's own
    URL) is made at once, as the gateway does, without waiting for a key (`HtmlServiceCalls`):
    the service gets the key of the call's mode (`CallMode::key()`: `DIRECT`, which is no key,
    `null`, for the continuation of the session; `ConnectionCode::DirectConnect` for a new
    connection, `RunCommand::connectTo()` the service itself, which starts a new session at
    the default route), with the context the gateway keeps (the response's, as `connectTo()`'s
    new session's, or the one before it for a response without one), and the lines typed with
    the user's key, which the gateway sends again; the page shows its response over the one
    before. The gateway makes 5 such calls in a row at most, then waits for a key: so does the
    page. A key that would **leave the service** (a response calling another service, a
    `ServiceCallCommand` in either mode, as `RunCommand::connectTo()` gives) is blocked: the
    page stays as it was, with `FrameworkMessage::WebLeave` on line 0 and the context it posted
    (the response, leaving the session, has none), so that the user carries on in the
    service. The key labels and that error are messages
    (`key.send`, `key.next`…, `web.leave`). The screen is drawn in the Minitel's colours, with
    double sizes, inverse video, underlining, blinking (of the character only, on its
    background, every 1.5 s, the other way round in inverse video) and mosaic pixels, as
    MiniPavi's emulator does, in HTML with inline CSS and no JavaScript. The text is drawn with the
    Minitel font of [Minitel-Canvas](https://github.com/Zigazou/Minitel-Canvas) (CC0, in
    `resources/fonts`, `HtmlFont::MINITEL_FONT`), which the page loads from its own URL rather
    than embedding it, so that the browser keeps it from one key press to the next:
    **`HtmlFont`** serves it at `fonts/Minitel.ttf` in the folder of the service's script
    (`/fonts/Minitel.ttf` for a service at its host's root, as the skeleton's; `HtmlPath::Font`),
    as `font/ttf` with `Cache-Control: public, max-age=31536000` (a year), whatever the font
    given to `withFont()`. The web server must send that path, as `/web`, to
    `public/index.php`, as the skeleton's nginx does every path, and PHP's built-in server
    (`php -S`) does, with or without a router script, the path after the script then being
    `PATH_INFO`; a font changed under the same URL shows once the browser's copy expires, or on
    a reload that skips the cache.

    **`HtmlRenderer`** draws the screen: `render($screen, $overlay)` is the screen in HTML (a
    `<div class="minitel">`, with `$overlay` over it), `style($fontUrl)` its CSS (the cell size in
    `--w`, `--h`, the Minitel font in `--font`) loading the font from `$fontUrl`, and
    `place($position, $length)` the style placing an element over a cell, with all of its geometry (position,
    size, its border included, and stacking above the screen), so the element's own style only
    says how it looks (it is inline, so it takes over the element's own `position`, `height`,
    `box-sizing` and `z-index`); the page around it is `HtmlForm`'s. Each cell takes one column
    and one row, as in MiniPavi's emulator: a character bigger than a cell (double width,
    height or size) is drawn at its size in each cell it covers, which shows its part of it on
    that cell's own background (a tall character's top half on the zone of the row above), and
    a double-width character in column 40 shows its left half only. In text, the G0 characters
    `0x60`, `0x7B`, `0x7D` and `0x7E`, which the Minitel font doesn't have, are drawn as the
    emulator draws them: a line across the middle of the cell, down its left or right edge, or
    across its top.
- **`EmulatorRedirect`** sends other browsers to an emulator that opens the service
  (`EmulatorConfig`): with an emulator configured (`EMULATOR_URL`, the local stack), that
  emulator and the gateway `GATEWAY_URL`, which reaches the service at
  `SERVICES_INTERNAL_HOST`; otherwise (a public server), the minipavi.fr emulator and gateway,
  with the URL the browser asked for. `EmulatorConfig::fromValues()` takes those values, read
  from the environment in the service's container.
- **`Service`** responds to a request of the gateway, without I/O:
  `$service->handle(GatewayRequest): ?GatewayResponse` (null for a disconnection or a
  background call of the gateway, `BGCALL-WM-...`, which have nothing to respond to). The
  request's key says how it is served (`Key::handleWith()`): a connection starts a new
  session, at the default route, and a function key (or a key the framework doesn't know)
  continues the user's. It runs the requests in its `Core\Sessions`
  (`new Service(new Sessions($serializer, $router), $messages)`), which start a new session
  or restore the `Context` the gateway sends back, and runs the controller of the current route
  until a response responds to the gateway. `Service` owns the context: a response says, through
  a `Flow` (see below), the state and parameters its controller keeps and what comes next. A context without route
  starts at the default route. One whose route the service doesn't have (e.g. removed in a new
  version) starts again there too, without what the user typed, which was for a screen that
  doesn't exist any more (the serializer refuses it with an `UnknownRouteException`).
  More than 10 page changes (`ChangePage`) in one request are taken as controllers
  changing to each other endlessly, and responded to with an error; give another limit with
  `KernelBuilder::withMaxPageChanges(20)` (or `new Sessions($serializer, $router, 20)`), 0 to
  forbid page changes.
  If serving a request fails (an exception or a PHP error, in a controller, a template, the
  context...), the error is logged (a refused context as a warning), and the user gets a
  message on line 0 (`FrameworkMessage::Error`, from the `$messages` of the constructor; see
  [Messages](#messages)): their next function key starts again at the default route.
- **`GatewayRequest`** is what the gateway sends: `key` (a `Minitel\Key`: a `FunctionKey` or a
  `ConnectionCode`, or null for another key; `GatewayRequest::keyOf()` reads it from what the
  gateway sends, `fctn()` gives its name back), `content` (the text typed), `context` (given back from the previous response) and
  `terminal`. **`GatewayResponse`** is what is sent back: `vdt`, `context` and `command`, what
  the gateway does next (a `Gateway\Command\Command`: a `WaitForKeyCommand`, the default, waiting for
  a key, then calling this service; an `InputCommand` reading a field; a `FormCommand` reading a
  form; a `ServiceCallCommand`
  calling a service at once, with its URL and `CallMode`). The command says which context goes
  with it (`Command::contextSent()`, which picks one of the response's
  `Gateway\Command\SessionContexts`): the session's when the gateway calls this service back in
  the session; a new session's (the default route, keeping nothing, signed) for a call as a new
  connection (`CallMode::Connect`), so that the service called doesn't read this one's. Not an
  empty one: the gateway keeps the context it had when a response gives none, and would send
  the session's to the service called. Each client sends a command its own
  way, with its `Gateway\Command\CommandSender`, whose method for it the command calls
  (`Command::sendWith()`). The commands are the framework's: a service sends them, but can't
  add one, since its clients wouldn't know it. The framework adds a command as a class
  implementing `Command` and a method of `CommandSender`, so that a client that doesn't
  send it can't be loaded. Both are plain values, so a
  service can be tested, or run elsewhere than PHP's web server, without `MiniPaviCli`.
- **Pages** are displayed for the user's terminal, which `<endkey>` depends on:
  `$page->display($request->terminal, $data)`; display elements get it too
  (`Element::toVdt(Terminal $terminal): Vdt`).
- **Logging:** `Service`, `ServiceRunner`, `Dispatcher` and `EmulatorRedirect` take an optional PSR-3 logger (`KernelBuilder::withLogger()` gives it to all of them, each logger given; e.g.
  Monolog, with its `ErrorLogHandler` for PHP's error log, as [the skeleton](https://github.com/remi-san/minipavi-service-skeleton) does) and log
  connections, disconnections and browsers sent to the emulator at info level, the handler
  of each request at debug level, a refused context (forged, expired or unreadable, which
  anyone can send) and a context at a route the service doesn't have at warning level, and
  errors at error level, a request that can't be read included. Each message is always the
  same, what varies being in its context (the exception, the function key, the route...), so that
  a log analyzer can group them:
  `new Service($sessions, $messages, $logger)`, `new ServiceRunner($service, $client, $logger)`,
  `new Dispatcher($handlers, $fallback, $logger)`, `new EmulatorRedirect($emulator, $logger)`.
  Without one, nothing is logged.
- **A `Controller`** runs on a `Request` and returns a `Response`. The request carries (as public readonly properties) and derives (as methods):
  - `$state` and `$parameters`: what the controller's previous response asked to keep,
    from one request of the gateway to the next, typed as the controller declares them (see
    [Typed state and parameters](#typed-state)): a case of its `State` enum
    (`ControllerState`: `Init`, `Display`, `InitInput`, `ReadInput`, or its own), and an
    object of its `Parameters` class;
  - `functionKey()`: the function key the user pressed, a `FunctionKey` (`Send`, `Next`,
    `Previous`, `Refresh`, `Summary`, `Guide`, `Cancel`, `Correction`), or null for a
    connection code; `connectionCode()` the `Minitel\ConnectionCode` (`Connect`,
    `DirectConnect`, `Disconnect`, `BackgroundCall`), or null for a function key; `$key` holds
    either, as a `Minitel\Key` (`$key?->value` is the name the gateway sent: `ENVOI`…, or
    `CNX`, `FIN`…), null when there is none: after a `ChangePage`, at the default route
    started again because the context's route is unknown, and for what the gateway sends that
    isn't a known key (e.g. `DIRECT`, after a `CallMode::Direct` call);
  - `$content`: the text typed, one string per line of the input field or per field of the
    form, in their order, and `contentAsString()`; the page reads it by field name
    (`$page->inputValues($request->content)->get('name')`, see below). It is raw, as
    received: nothing bounds it to the page's input, since anyone can post a request
    directly, so read it through `inputValues()`, and validate it, as the service must
    anyway;
  - `$terminal`: where the user connects from (`$remoteAddr`), and how: `isAdapter()` (an
    ESP32 or Minimit adapter, whose function keys need Shift) and `isTelnetOrPhone()`.

  Each response is built from its own class, in `Controller\Response\`:

  | Response | Effect | State kept by default |
  |---|---|---|
  | `new DisplayPage($vdt)` | sends Videotex content to the gateway; the next key comes back to this controller. For content that reads no input (a message, a screen drawn without a `Page`) | `ControllerState::ReadInput` |
  | `RunCommand::readInput($vdt, $command)` | sends content and the command reading the page's input (`Page::inputCommand()`, a `ReadingCommand`: an `InputCommand` for the page's `Minitel\InputField`, where it is, its size and the keys validating it, or a `FormCommand` for its `Minitel\InputForm`; and its prefill) to the gateway. For a page, with or without an input: `inputCommand()` is `null` for a page without one, and only the content is sent, as `new DisplayPage($vdt)` does | `ControllerState::ReadInput` |
  | `new ChangePage($route, $parameters)` | switches to another controller, which runs at once: at its initial state (`Controller::initialState()`), with `$parameters` (a `Parameters` object, or none), without the user's input; this controller is reset | none: this controller is reset (its initial state, the defaults of its parameters) |
  | `RunCommand::connectTo($url, $vdt)` | sends the user to another service, as a new connection (a `ServiceCallCommand` with `CallMode::Connect`), with a new session's context (the default route, keeping nothing) instead of this one's: the other service gets nothing of this session's context. What the user typed last still goes to it: the gateway sends it with each call, and only a command reading an input clears it, so this can't be cleared from the service's side. A user coming back from it is a new connection too, starting a new session at the default route | none: nothing is kept for the return |

  Every response but `ChangePage` responds to the gateway and ends the request. Their state and
  parameters are what this controller keeps for its next run: a `State` (a case of the
  controller's own enum, if it has one), and a `Parameters` object (none by default). Give
  others after the content and the command (for `new DisplayPage()` and `readInput()`, by
  name to give only one), e.g.
  `RunCommand::readInput($vdt, $command, parameters: new DirectoryParameters(2))`.
  `new RunCommand($vdt, $command, $state)` sends any other `Command`, keeping the state
  given, which it requires (`null`: the initial state), in the context the command sends
  (not in a call to another service, which sends a new session's).
  `Response` doesn't know these classes: a response of your own (see below) is built the
  same way.
  They are readonly, and don't change the context. `Response` is an interface: `Service`
  calls the response's `continueWith(Flow $flow): GatewayResponse`, where it says what
  comes next:
  `$flow->keep($state, $parameters)` keeps them for this controller,
  `$flow->respond($vdt, $command)` ends the request with that response to
  the gateway, and `$flow->goTo($route, $parameters)` resets this controller and runs
  another one, giving its gateway response. Every response but `ChangePage` extends
  `KeepingResponse`, which keeps the state and parameters it is built with, then calls its
  `next(Flow $flow)`. A response of your own does the same, without a change to `Service`:

  ```php
  final readonly class ClearAndShow extends KeepingResponse
  {
      public function __construct(private Vdt $vdt)
      {
          parent::__construct(ControllerState::ReadInput, null);
      }

      protected function next(Flow $flow): GatewayResponse
      {
          return $flow->respond(Vdt::clearScreen()->append($this->vdt));
      }
  }
  ```

  A response that keeps nothing (it doesn't call `$flow->keep()`, so the controller keeps
  what it had) can implement `Response` directly, with `@implements Response<never>`, as
  `ChangePage` does: that makes it a response of any controller. Give a controller's enum
  (`Response<ControllerState>`, or its own) only to a response that calls `keep()` itself.

- **`AbstractController`** runs the method of the request's state, so a controller only
  writes what each state does:

  ```php
  /** @extends AbstractController<NoParameters> */
  final class HomeController extends AbstractController
  {
      public const NAME = 'home';

      public function __construct(private Page $page) {}

      // What it keeps besides its state: nothing
      public function parametersType(): ParametersType
      {
          return ParametersType::none();
      }

      // Shows the screen (onInit() and onInitInput() do the same, unless overridden)
      protected function onDisplay(Request $request): Response
      {
          return RunCommand::readInput($this->page->display($request->terminal), $this->page->inputCommand());
      }

      // Handles the key pressed and what was typed
      protected function onReadInput(Request $request): Response
      {
          if ($request->functionKey() === FunctionKey::Guide) {
              return new ChangePage('help');
          }

          return RunCommand::readInput(Vdt::line0('Unknown code'), $this->page->inputCommand());
      }
  }
  ```

  A state it doesn't know (e.g. kept by an older version of the service) starts it again.
  A controller with states of its own implements `Controller` with its own `State` enum.

- **What the user types** is read through the page, as `Minitel\InputValues`:
  `$page->inputValues($request->content)` names the texts sent back by the page's input:
  for a `<form>`, by field name (`get('name')`, which throws an `InvalidValueException` for
  a name the form doesn't have); for an `<input>`, its lines (`texts()`, as for every
  input). They are bounded by the input, to what a Minitel can send at most: an `<input>`
  gives no more than its `lines`, a `<form>` no more than its fields (a field without text
  is empty), and each text is cut to its field's `length`, counted in characters, as the
  gateway counts them (an accented letter is one, two bytes in UTF-8). They are still what
  the user typed: validate them (a page without input gives the lines as received). The
  same values prefill the input: `$page->inputCommand($prefill)`, with
  `InputValues::fields(['name' => 'Rémi'])` for a form (a field left out is empty; a name
  the form doesn't have, values by line, or a text for a masked field throw an
  `InvalidValueException`),
  `InputValues::lines('…')` for a field, or the values read, to show a form again with what
  was typed:

  ```php
  protected function onReadInput(Request $request): Response
  {
      $values = $this->page->inputValues($request->content);
      if ($values->get('name') === '') {
          return RunCommand::readInput(Vdt::line0('Nom ?'), $this->page->inputCommand($values));
      }
      // ... $values->get('name'), $values->get('city')
  }
  ```

  On a form with a masked field (a password's), leave that field out of the values that
  show it again, e.g. `InputValues::fields(['login' => $values->get('login')])`, so that it
  comes back empty: a text typed in it would be a prefill, which `inputCommand()` refuses.

- **`PaginatedController`** shows the items of a `PaginatedList` one page at a time: Suite
  and Retour change page, with "Première page" / "Dernière page" on line 0 at the ends
  (`FrameworkMessage::FirstPage`, `LastPage`: see [Messages](#messages)), Répétition redraws
  the page, and the page index is kept in `PageParameters`. A `ChangePage` to it with
  `PageParameters` opens it at that page (`OpeningPage::Given`, the default), or at the first
  one with `new PaginatedController($page, $list, $otherKeys, $itemsPerPage, OpeningPage::First)`;
  without parameters, as when the user comes back to a list left before, at the first page.
  It is built with:
  - the `Page` showing the list;
  - the **`PaginatedList`**: its data, the number of items and the data of a page from its
    `Paginator`. The page's template gets this data and the paginator's variables
    (`Paginator::toArray()`): the data can't give `page`, `pageCount`, `itemCount`, `perPage`,
    `firstItem` or `lastItem`, which `ShownPage::display()` refuses with a `LogicException`
    naming them;
  - the **`OtherKeys`**, which handle the other keys (`respond()`) on the `ShownPage`, with
    `$page->display()`, `$page->stay($vdt)` (reads the next input on the page, after `$vdt`),
    `$page->next()` / `previous()` (the next or previous page, or the end message),
    `$page->message()` (a message of the page) and `$page->parameters()` (the `PageParameters`
    keeping the page, for a response reading the next key on it, e.g. a `DisplayPage` with a
    message on line 0); **`StayOnPage`**
    for a list that only turns its pages, the other keys staying on the page;
  - the number of items per page (at least 1): as many as the page has room for.

  ```php
  final readonly class DirectoryList implements PaginatedList
  {
      public function __construct(private Directory $directory) {}

      public function itemCount(): int
      {
          return $this->directory->count();
      }

      // The template also gets the paginator's variables: {{page}}, {{pageCount}}, {{itemCount}}...
      // which the data can't give too
      public function pageData(Paginator $paginator): array
      {
          return ['services' => $this->directory->getServices($paginator->offset(), $paginator->perPage)];
      }
  }

  final readonly class DirectoryKeys implements OtherKeys
  {
      public function respond(Request $request, ShownPage $page): Response
      {
          return match ($request->functionKey()) {
              FunctionKey::Summary => new ChangePage('home'),
              FunctionKey::Send => $page->next(),
              default => $page->stay(),
          };
      }
  }

  // The route's controller: 4 services a page
  new PaginatedController($page, new DirectoryList($directory), new DirectoryKeys(), 4);
  ```

- **`Paginator`** (`new Paginator($itemCount, $perPage, $index)`) is a page of `$itemCount`
  items, `$perPage` at a time (immutable; there is always one page, empty without items, and an
  index out of the pages is kept within them):

  | Property or method | Gives |
  |---|---|
  | `offset()`, `$perPage` | what to retrieve for the page (e.g. `LIMIT` / `OFFSET` of a query) |
  | `slice($items)` | the page's items, out of a list of all of them |
  | `$index`, `number()` | the page, from 0 (what `PageParameters` keeps) and from 1 (what the user sees) |
  | `$itemCount`, `pageCount()`, `itemCountOnPage()` | the number of items, of pages, and of items on this one |
  | `firstItem()`, `lastItem()` | the numbers of its first and last items, from 1 (0 without items) |
  | `isFirst()`, `isLast()`, `next()`, `previous()`, `at($index)` | where it is, and the pages around it (`next()` and `previous()`: null at the ends) |
  | `toArray()` | the variables of a template: `page`, `pageCount`, `itemCount`, `perPage`, `firstItem`, `lastItem` |

- <a id="typed-state"></a>**Typed state and parameters.** What a controller keeps is typed
  from end to end, and the static analysis checks it. A controller declares:
  - `initialState()`: a case of the enum of its states, backed by text or an int,
    implementing `State` (`ControllerState::Init` for an `AbstractController`);
  - `parametersType()`: the type of its parameters, a `ParametersType` of a class implementing
    `Parameters` (`ParametersType::of(DirectoryParameters::class)`, or `ParametersType::none()`
    for none). The class is immutable (readonly): the context keeps the object the controller
    is given, so changing it would change what the route keeps;

  and gets them typed: `Request<TState, TParameters>`, `$request->state` and
  `$request->parameters`. Its responses keep a case of its enum and an object of its class
  (null: the initial state, the default parameters); another type is an error. The state
  `new DisplayPage($vdt)` and `RunCommand::readInput()` keep by default is
  `ControllerState::ReadInput`: a controller with its own enum gives them one of its states,
  as `SearchController` does below.

  Static analysis checks it (Mago, which the framework is checked with): a response is typed by the states it keeps
  (`Response<ControllerState>`, `Response<SearchState>`), and `run()` returns a
  `Response<TState>` of the controller's. A response keeping another enum's state, such as the
  default `ReadInput` in `SearchController`, is reported there, instead of failing at run
  time. A method returning a response for the controller says which, e.g.
  `@return Response<SearchState>` (an `AbstractController`'s `onDisplay()` and
  `onReadInput()` already return `Response<ControllerState>`). `ChangePage` keeps no state
  (`Response<never>`): any controller can return it. To keep the initial state with
  `new DisplayPage()`, give it (`SearchState::Init`) rather than `null`, which the analyzer
  types as the default.

  ```php
  final readonly class DirectoryParameters implements Parameters
  {
      public function __construct(public int $page = 0) {}

      // From what the context kept: a missing or invalid value gets its default
      public static function fromValues(Values $values): static
      {
          return new self(max(0, $values->int('page')));
      }

      public function toArray(): array
      {
          return ['page' => $this->page];
      }
  }

  enum SearchState: string implements State
  {
      case Init = 'init';
      case ReadQuery = 'read-query';
  }

  /** @implements Controller<SearchState, DirectoryParameters> */
  final class SearchController implements Controller
  {
      public function initialState(): SearchState
      {
          return SearchState::Init;
      }

      public function parametersType(): ParametersType
      {
          return ParametersType::of(DirectoryParameters::class);
      }

      public function run(Request $request): Response
      {
          $page = $request->parameters->page;            // DirectoryParameters
          if ($request->state === SearchState::ReadQuery) {
              // ...
          }

          return RunCommand::readInput($vdt, $command, SearchState::ReadQuery, new DirectoryParameters($page + 1));
      }
  }
  ```

  `Values` reads what the context kept (JSON, from a previous request, possibly of another
  version of the service, or forged): `int($name, $default)`, `string()`, `bool()` and
  `array()` coerce what is safe (`'12'` or `12.0` to `12`, `'+007'` to `7`, a number to text, `1`/`0` and
  `'true'`/`'false'` to a bool), and give the default for anything else.

  Behind it, `RouterBuilder::addRoute()` binds each controller with its types (`Route`), in
  the immutable `Router` it builds, and the `Context` keeps a `RouteContext` per route.
  `Core\Context\ContextSerializer` writes it as JSON (the enum's value and `toArray()`), and restores it
  with these types (a state the enum doesn't have is the initial one, routes kept that the
  router doesn't have are dropped, and a context whose current route it doesn't have is
  refused with an `UnknownRouteException`). `initialState()` and `parametersType()` are called for
  routes that don't run: they must not use the controller's properties, so that lazy
  controllers stay unbuilt.

  **The context holds 64,000 characters at most**, signature included: what the gateway
  gives back (it cuts the rest, and the next request's context couldn't be read).
  The state and parameters every route keeps are in it, so keep what finds the data again (a query, a page, an identifier), not the data itself (a list of
  results). A longer context isn't sent: `GatewayResponse` refuses it
  (`InvalidValueException`, naming its length), and the request is responded to as an error
  (see `Service`).

- `Minitel\ConnectionCode` names the connection codes of `Request::$key` (`CNX`,
  `DIRECTCNX`, `FIN`, and the start of background calls, `BGCALL-WM-`): `ConnectionCode::of($key)`,
  `Request::connectionCode()`, or `GatewayRequest::$key`.
- A `Minitel\Key` tells a `Minitel\KeyHandler` what happened, through the handler's method for
  it (`$key->handleWith($handler)`): `pressed(FunctionKey)`, `connected(ConnectionCode)`
  (`Connect` or `DirectConnect`), `disconnected()` or `calledInBackground()`. `Service` serves a
  request this way, and `Request::functionKey()` and `connectionCode()` read the key this way:
  code that does something different for each kind of key implements a `KeyHandler`, rather
  than asking the key which kind it is.

### XML files of a service

A service reading XML files of its own (a directory, articles...) reads them with
**`Xml\XmlDocument`**, as the framework reads its pages and messages: with SimpleXML,
CDATA sections as text, and each error as an `Xml\XmlException` giving the file and the line
of the first one, rather than PHP warnings. libxml's setting (`libxml_use_internal_errors()`)
is restored, and its error buffer cleared: read the errors left there before calling it.

- `XmlDocument::withRoot($xml, $name, root: 'articles')` gives the root element, which must
  be `<articles>`: otherwise `"<name>: root element must be <articles>, not <other>"`.
- `XmlDocument::load($xml, $name)` gives the root element, whatever it is.
- Malformed XML is `"<name> line <n>: <libxml's message>"`, or `"<name>: invalid XML"` when
  libxml gives no error (empty content, with libxml 2.9). `$name` is the file's name in these
  messages.

```php
final class ArticleXmlParser
{
    /** @throws ArticleXmlException */
    public function parse(string $xml, string $name): Article
    {
        try {
            $root = XmlDocument::withRoot($xml, $name, root: 'article');
        } catch (XmlException $e) {
            throw new ArticleXmlException($e->getMessage(), previous: $e);   // the service's own error
        }

        // ... read $root (a \SimpleXMLElement)
    }
}
```

### Errors

Every error of the framework implements **`MiniPaviService\MiniPaviServiceException`** (a
`\Throwable`): a service catches them in one place, or each by its type, which keeps its SPL
parent.

| Exception | Is a | For |
|---|---|---|
| `InvalidValueException` | `\InvalidArgumentException` | a value the framework can't take: a `Position` off the screen, a `Paginator` with a negative item count or no item per page, an empty `HmacContextSigner` key or a context lifetime under a second or over a year (`HmacContextSigner::MAX_LIFETIME`), a `SERVICE_URL` that `ServiceUrl` can't read or `TRUSTED_PROXIES` that `RequestOrigin` can't read, a font file that `KernelBuilder::withFont()` or `HtmlFont` can't read, Videotex drawing more cells than a `DrawingLimit` allows, parameters the context can't write (text that isn't UTF-8), a context longer than the 64,000 characters the gateway gives back (`GatewayResponse`)... |
| `Page\Building\PageXmlException` | `\RuntimeException` | a page file missing, or invalid, with its file and line (see [Page XML format](#page-xml-format)) |
| `Page\Template\TemplateException` | `\RuntimeException` | a template that can't be displayed with its data, with its file and line |
| `Xml\XmlException` | `\RuntimeException` | an XML file read with `XmlDocument` that isn't well-formed, or whose root is another element, with its file and line (see [XML files of a service](#xml-files-of-a-service)); the framework's parsers throw theirs instead |
| `Message\MessagesException` | `\RuntimeException` | a messages file that can't be read, messages without text, or a message that can't be shown with its variables, naming it (see [Messages](#messages)) |
| `Core\Routing\UnknownRouteException` | `\Exception` | a route the router doesn't have: a context at a route removed, or a controller going to it |
| `Core\Context\UnreadableContextException` | `\RuntimeException` | a context that isn't a JSON object |
| `Core\Context\Signing\ForgedContextException` | `\RuntimeException` | a context the signer didn't sign |
| `Core\Context\Signing\ExpiredContextException` | `\RuntimeException` | a context the signer signed, past its lifetime |
| `Core\Context\RefusedContextException` | an interface | the three of a context that isn't restored: `UnreadableContextException`, `ForgedContextException`, `ExpiredContextException` (the last two also for an input, or lines kept, that the web client's page posts back unsigned or expired: `ContextPageSigner`) |
| `Client\Html\RefusedPageException` | `\RuntimeException` | a page the browser posts back that the web client refuses: a hidden value over 32 KB (`HtmlForm::MAX_POSTED_BYTES`), a screen drawing more than 32,768 cells (`HtmlForm::MAX_POSTED_CELLS`), more lines than an input has, a key its input isn't validated with, or an input or lines kept sealed to another context (`PageSeal`) |
| `Gateway\RefusedRequestException` | an interface | a request refused, as anyone can send one: a `RefusedContextException` or a `RefusedPageException` (logged as a warning, `Request refused`, and responded to with the error response) |

A mistake in the service's code that the framework finds is a `\LogicException`, not one of
these: it is fixed in the code, not caught. It is found at boot for two display elements of
the same tag, or of a tag of the page format (`PageXmlParser`), a route added twice
(`RouterBuilder::addRoute()`), a default route that isn't a route (`RouterBuilder::build()`),
and a context neither signed with a key nor said unsigned (`KernelBuilder::build()`); and
when run for a controller keeping a state or parameters of another type than it declares,
too many page changes in one request, a request that didn't go through `WithUrls`, a
response sent once output has started (`ResponseEmitter`), or a `ServiceTester` without
PHPUnit, or asked for a response there isn't (before `connect()`, or to a request the
service doesn't respond to). An exception of the service's own code (a controller, an
`ElementBuilder`, a variable's `__toString()`) goes through as it is.
Serving a request, `Service` catches them all, logs them and responds with an error (see
`Service` above); the errors of the [command line](#command-line) are shown by Symfony
Console.

## Testing a service

`Testing\ServiceTester` scripts a session of a user against a service, without the gateway,
in a PHPUnit test. **It is for tests only**: it uses PHPUnit's assertions, which the
framework suggests and doesn't require, so add `phpunit/phpunit` to the service's
`require-dev` (without it, `ServiceTester::for()` says so), and don't use it in the service's
own code. It is in the framework's `autoload` all the same, as Composer never loads a
dependency's `autoload-dev`: a package can't give the projects using it classes for their
tests only, short of a package of their own. That costs a service nothing in production: its
autoloader loads a class only when it is used (PSR-4), and nothing but its tests uses
`Testing\`. It is built from the
service's `KernelBuilder`, and runs the `Service` its `Kernel` would, wired the same way (its
context key, maximum of page changes, messages and loggers: `KernelBuilder::buildService()`,
with the tester's `ErrorRecorder` added to the loggers, `withLogger()`). As for `build()`,
the builder says how the context is signed: a test that has no key says it isn't
(`withUnsignedContext()`), as the context never leaves the test; without either,
`ServiceTester::for()` throws a `\LogicException`. It runs the service on requests built in memory, gives the context of each response back with the next
request (keeping the one before when a response has none, as the gateway does:
`GatewayResponse::contextKept()`), and plays every response since the connection on a simulated `Screen`, as the Minitel
keeps what isn't cleared:

```php
$tester = ServiceTester::for(KernelBuilder::for($router, $messages)->withUnsignedContext());   // optionally, a Terminal

$tester->connect()->assertRoute('home')->assertScreenContains('BIENVENUE')
    ->type('2')->press(FunctionKey::Send)->assertRoute('games')
    ->press(FunctionKey::Summary)->assertRoute('home');
```

- `connect()` starts a new session (an empty screen, no context, nothing typed), `type(...$lines)` gives
  the text of the input for the next key (one string per line of a field, or per field of a
  form, in their order), `press(FunctionKey)`
  sends a key, and `disconnect()` checks a disconnection gets no response.
- `assertScreenContains()`, `assertScreenNotContains()`, `assertLineContains($row, ...)` and
  `assertLine0()` check the screen as text, accented characters included, as a Minitel
  shows them (`Screen::text()`: `_` for a G2 character it doesn't have); `assertRoute()` the route the user's next key goes to, and
  `assertConnectsTo($url)` a connection to another service (`RunCommand::connectTo()`). A
  failed assertion shows the screen.
- `screen()`, `response()` (the last `GatewayResponse`) and `context()` (the one the next key
  is sent with) give the rest, for other assertions.
- **The service's exceptions fail the test where they happen.** `Service` responds to an
  exception with its error message (see `Service`), which a test would only find on the
  screen, the exception lost. The tester records what the service logs at `error` and above
  (`Testing\ErrorRecorder`), besides the builder's loggers, which keep receiving everything,
  and the action during which the service fails (`connect()`, `press()` or `disconnect()`)
  rethrows the exception, with its message and trace. A refused request (e.g. a context
  forged, expired or unreadable: `RefusedRequestException`) isn't rethrown, as it is logged
  as a warning, not an error: the test sees the error response, `FrameworkMessage::Error` on line 0. A test of an
  error says so before the action, with `expectError()` (any exception) or
  `expectError(SomeException::class)`: the action then fails if the service doesn't fail, or fails with another exception, and the test
  goes on with the screen the user sees (a failed disconnection gets the error response
  too). It is for the next action only, and checked by it: `expectError()` with no action
  after it fails nothing:

  ```php
  $tester->connect()
      ->expectError(ArticleNotFound::class)->type('999')->press(FunctionKey::Send)   // the service's own exception
      ->assertLine0('Erreur ! Sommaire pour revenir');
  ```

To test the service as it is served, give the tester the same `KernelBuilder` as its
`public/index.php`, from the same wiring: [the skeleton](https://github.com/remi-san/minipavi-service-skeleton) keeps it in `config/container.php`, which
its `public/index.php` and its `tests/` both require.

## Messages

Text shown on the Minitel is not written in the code: it is read from messages files, by name.

- **Names** are enum cases implementing `Message\Message`, whose value is the name in the
  files: `FrameworkMessage` for the framework's (`error`, `page.first`, `page.last`,
  `endkey`, `endkey.shift`, and for the HTML view the key labels `key.*` and `web.leave`), and an enum of its own for a service's.
  A text is by name, whatever the enum: a case of a service's enum named `error` would share
  the text of `FrameworkMessage::Error`. To give a framework message another text, redefine
  its name in the messages file; `check()` refuses two cases of different enums with the same
  name (`MessagesException`, naming both).
- **Texts** come from `config/messages.xml` in the framework (its defaults,
  `MessagesXmlParser::defaults()`, read where the service is built), then the service's
  messages file over them, then a page's
  `<message>` over those, for that page. A text can have `{{placeholders}}`, as in page
  templates: `{{name}}`, or a dotted path through arrays and public object properties
  (`{{user.name}}`).
- **Always given:** `Service`, `PageXmlParser` and the pages take the messages as a required
  argument, never a hidden default: pass `(new MessagesXmlParser())->defaults()` for the
  framework's only.

```xml
<messages xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance"
          xsi:noNamespaceSchemaLocation="../vendor/remi-san/minipavi-service/schema/messages.xsd">
  <message name="service.unknown">Service inexistant</message>
  <message name="connected.from">Connexion de {{remoteAddr}}</message>
  <message name="page.last">Fin de la liste</message>   <!-- redefines the framework's -->
</messages>
```

```php
enum AccMessage: string implements Message
{
    case UnknownService = 'service.unknown';
    case ConnectedFrom = 'connected.from';
}

// Composition root: read and checked at startup (every message of these enums has a text,
// and no two of them have the same name)
$parser = new MessagesXmlParser();
$messages = $parser
    ->parseFile("$config/messages.xml", $parser->defaults())
    ->check(...FrameworkMessage::cases(), ...AccMessage::cases());
$parser = new PageXmlParser($messages);              // pages redefine them with <message>
$service = new Service(new Sessions(new ContextSerializer($router), $router), $messages, $logger);  // for its error message

// In a controller: the page's text, its placeholders replaced
Vdt::line0($this->page->message(AccMessage::ConnectedFrom, ['remoteAddr' => $addr]));
```

A `{{...}}` that isn't a placeholder (`{{1}}`, `{{user-name}}`, which would be shown as it is)
is a mistake in the text, found when the messages are read, not when one is shown (as in any
text or attribute of a page, see [Page XML format](#page-xml-format)):
in a messages file or a page's `<message>`, an error of the file with its line
(`MessagesException`, `PageXmlException`), which `minipavi lint` reports; in texts given in
code (`new Messages([...])`, `with([...])`), a `MessagesException` naming the message, when
they are built. A message without text, or a placeholder without its variable or whose value
isn't text (an array, an object without `__toString()`), is a `MessagesException` naming the
message, when it is shown; a messages file that can't be read is a `MessagesException` with
the file and line. `schema/messages.xsd` describes messages files.

### Reading files

`PageXmlParser` (pages and their `.vdt` files, through `PageFiles`), `MessagesXmlParser`
(messages files, the framework's included) and `HtmlFont` (the font of the HTML client)
read files through an `Io\FileReader`: `read($file)` gives the content, or `null` if it can't
be read. By default it is `Io\Files`, which reads them from disk. Give another as their last
argument to read them from elsewhere, e.g. from memory in a test:

```php
// $files implements FileReader
$messages = (new MessagesXmlParser($files))->parseFile('messages.xml', (new MessagesXmlParser())->defaults());
$parser = new PageXmlParser($messages, files: $files);
```

`MessagesXmlParser::defaults()` reads the framework's messages (`config/messages.xml`, in the
framework's folder) through its reader too. With a reader that doesn't have them (e.g. one
from memory), read them with a `MessagesXmlParser` built without a reader, as above, or have
the reader fall back to `Io\Files`.

The commands of the [command line](#command-line) take theirs too: `Cli\PreviewCommand` reads
the files it is given (the page and its `.vdt` files, the data, `--messages`) through a
`FileReader`; `Cli\LintCommand` finds the files of the paths it is given through an
`Io\FileFinder` (`find($path, $extension)`: the file at the path, or the files with the
extension of the folder and its subfolders, sorted; `null` if there is nothing at the path)
and reads them (the pages and their `.vdt` files, `--messages`) through a `FileReader`; and
`Cli\VdtOffsetCommand` reads its input through a `FileReader` and writes its output through an
`Io\FileWriter` (`write($file, $content)`, `false` if it can't), all `Io\Files` by default.

## Page XML format

A page file has a `<page>` root, read by `PageXmlParser`. Errors throw a `PageXmlException`
giving the file and line. They are found when the page is parsed (`minipavi lint` parses every
page, see [Command line](#command-line)): the elements of a static page, and those of a
template without placeholders, are built then (a missing `.vdt` file, an unknown color...).
Only a template's elements with placeholders are built when displayed, and their errors throw
a `TemplateException`, with the file and line too; in a `<foreach>`, so is an element's `row`. The screen is 40 columns × 24 rows (row 0 is the status line), and
elements are drawn in order:

| Element | Draws |
|---|---|
| `<background>file.vdt</background>` | Videotex page from the page's folder or one of its subfolders (e.g. `images/logo.vdt`; `/` or `\` between folders, but not first, nor `..` or a Windows drive such as `C:`), sent as is (e.g. made with a Videotex editor). Put it first to draw over it. |
| `<image row col>file.vdt</image>` | Videotex picture from the page's folder or one of its subfolders, drawn with its top-left cell (row 1, column 1 of the file) at `row`, `col` (default 1, 1): what goes past the screen is cut, and it doesn't clear the screen. In a template, the file name can be a placeholder (`{{game.image}}`), and in a `<foreach>`, `row` is relative to the item, to show a picture per item |
| `<text row col align="center" color bg size fill="yes">…</text>` | text; `size`: normal, double-height, double-width, double; `fill="yes"` paints the rest of the row with `bg` (see below). It must end in the last column at the latest, counting the space before a `bg` (see below) and two columns per character in double width or double size: a text that goes past it, which would go on on the next row, is refused, as a `<key>` that does. So is a `size` the Minitel draws at normal size on its row: any but normal on row 0, double-height or double on row 1. In a template, a text with placeholders is checked once they are replaced, and in a `<foreach>`, its row once its item is drawn |
| `<line row col length char color/>` | horizontal line; `char`: top (`_`, a line across the bottom of each cell), middle (`` ` ``, across the middle of each cell), bottom (`~`, across the top of each cell: the Minitel draws these three as lines) or any character shown in one cell, written as any text (`é`, `£` or `→` in G2, `ü` as `u`, `?` for one the Minitel doesn't have), then repeated; one shown as several (`ß` as `ss`, `€` as `EUR`) is refused |
| `<key row col color bg>Envoi</key>` | function key badge, in reverse video (`bg`: around it): a space at `col`, the label in reverse video with a space on each side, and a space ending it, so the label's length + 4 cells (`col="32"` for `Envoi` to end the row). The label must end in the last column at the latest (`col="34"` for `Envoi`): a key whose label goes past it is refused, as a `<line>` that does. What would go past the last column, the space after the label or the one ending the badge, is left out rather than written on the next row |
| `<endkey row color/>` | once per page (even in an `<if>` and its opposite: put it outside them), not in a `<foreach>`: "Connexion/fin" hint, centered, with "[Maj] +" for ESP32/Minimit adapters (messages `endkey`, `endkey.shift`). Its labels must fit on a row, as for an adapter (the terminal is known only when it is displayed): with the label of Shift, at most 38 characters, otherwise it is refused |
| `<input row col length lines validwith mask/>` | input field read by `Page::inputCommand()` (default: row 13, 1 line, as an `InputField`, to the end of the row) |
| `<form validwith>` with `<input name row col length mask/>` in it | form read by `Page::inputCommand()`, instead of an `<input>`: a one-line field per `<input>` (default: row 1, column 1, to the end of the row), read by its `name` (`Page::inputValues()`); see below |

- `validwith`: keys validating the input, separated by spaces (default `envoi`): envoi, sommaire,
  retour, repetition, guide, suite (`FunctionKey::xmlName()`). Correction and Annulation edit
  what is typed, so the gateway never sends them while an input is read: they can't validate
  it. A one-line field is a text input; with several lines, a message, where Suite and Retour
  move between the lines, so they can't validate it either (`InputField` refuses these keys).
- `<form>`: at the top level of the page, one per page (and not with an `<input>`), without
  placeholders. Its fields are its `<input>`s (1 to 30, nothing else), each with a `name`
  unique in the form, on rows 1 to 24, not sharing a cell, without `lines` or `validwith`.
  The gateway draws them over the page, as dots of their length, with their prefill; the
  cursor starts in the first. Suite and Retour move to the next field and back, Correction
  and Annulation edit the field, so they can't validate the form: its `validwith` keys can
  only be envoi (the default), repetition, guide and sommaire. Sommaire always validates a
  form, as the gateway doesn't let it be turned off (`InputForm` adds it). What is typed comes
  back one text per field, in their order.
- `mask`: a password's field, masked: the Minitel shows that character for each one typed
  (`mask="*"`), and the gateway sends back what was typed. It is one character from space to
  `~` (printable ASCII: the gateway writes it to the Minitel as it is), on an `<input>` of
  one line, the default (the gateway shows what is typed in a message as it is, so a masked
  `<input>` of several lines is refused), or on any field of a
  `<form>` (`Minitel\Mask`, on `InputField` and `FormField`). A masked field isn't
  prefilled: the gateway would show its prefill as it is (for good in an `<input>`, until the
  cursor reaches it in a `<form>`), so `Page::inputCommand()` throws an
  `InvalidValueException` for a text to prefill it with (an empty one is fine). On a page
  with `echo="on"`, the Minitel itself shows what is typed, in clear. `HtmlClient` shows a
  masked field as a password input (`type="password"`), with the browser's own dots, and,
  once it is sent, the mask for each character typed, as the Minitel does.
- Colors: black, red, green, yellow, blue, magenta, cyan, white.
- Without them, `row` and `col` are 1 (`row` is 0 in a `<foreach>`: the item's first row);
  `color` is white for `<text>` and `<line>`, green for `<key>` and `<endkey>`; a `<text>` is
  left aligned and doesn't fill its row; `<line>` is `middle`, to the end of the row; and
  `<endkey>` is on the last row (row 23 for ESP32/Minimit adapters).
- A `<text>`'s `bg` is a zone attribute on a Minitel: it starts at a space and runs along the
  row up to the next one. So a text with `bg` is written after a space of its size (two
  columns in double width), which takes the cell before it, or, at the start of the row, the
  text moves one character right (a centered `fill="yes"` text is painted from column 1).
  Leave a free cell (two in double width) before a `<text bg>` that follows something on its
  row, or that cell is overwritten; and a text with `bg` as wide as the row doesn't fit on
  it (refused). Without `fill="yes"`, a space on black after it, in the cell
  after it, ends the colour, so that it doesn't run over what the row already shows; with
  it, the rest of the row is painted (both rows in double height or double size), at
  normal width, so that the rows after it are left as they are. Ending in the last column,
  or with no room left for a whole double-width space, nothing is written after it.

`<page>` can also set up the Minitel, sent by `Page::display()` around the content (`keyboard`
and `echo` left out are left as they are):

| Attribute | Values | Sets |
|---|---|---|
| `keyboard` | `uppercase`, `lowercase` | the case of the letters typed (the Minitel starts in uppercase) |
| `echo` | `on`, `off` | whether the Minitel shows what is typed itself: `off` when the gateway's input commands show it |
| `scroll` | `on`, `off` | whether the screen scrolls up past the last row once the page is drawn: `off` (the default) for page mode |

A page is always drawn in page mode: in roll mode, writing the last cell of the last row
(a `<line row="24">`, a `<text>` ending in column 40 on row 24, a picture covering that cell)
would scroll the whole screen up one row. With `scroll="on"`, roll mode is switched on once
the page is drawn, for what comes after it (what the user types, messages).

e.g. `<page type="static" keyboard="lowercase" echo="off" scroll="off">`, for a screen
reading what the user types.

At its top level, `<message name="page.last">Fin de l'article</message>` redefines a message
of the service for this page (see [Messages](#messages)).

`<page type="static">` is drawn as is. `<page type="template">` can also have placeholders and
instructions, filled in with the data given to `Page::display($terminal, $data)`:

| Syntax | Meaning |
|---|---|
| `{{name}}`, `{{service.code}}` | placeholder, in any text or attribute (not in `<input>`); dotted paths go through arrays and public object properties (or those an object gives through `__isset()` and `__get()`): any other is an unknown variable. A `{{...}}` that isn't a placeholder (`{{1}}`, `{{user-name}}`, `{{user.}}`), which would be shown as it is, is refused in any page, static or template, in any text or attribute, when the page is read |
| `<foreach items="services" as="service" row="5" step="2">…</foreach>` | repeats its content for each item of the variable `items` (a name or a dotted path, as an `<if>`'s `test`, not a `{{placeholder}}`), `step` rows apart (default 1), from `row` (default 1, 0 inside another `<foreach>`). Inside, rows are relative to the item (0 = its first row), and `loop.index` (from 1), `loop.count`, `loop.first` and `loop.last` are available. The items are an array or any iterable: a generator, or another `Traversable`, is read once when the page is displayed, so that every `<if>` and `<foreach>` naming it sees the same items |
| `<if test="loop.last">…</if>` | content shown only if the variable is set and not empty (as PHP tests it; a collection, or an iterable such as a generator, when it has items) |
| `<if test="!loop.last">…</if>` | … or only if it is not |

### Elements of a service

`PageXmlParser` takes, after the messages, all the display elements of the pages: a
`Page\Parser\PageElements`, the framework's (`StandardElements`) by default. A service adds its
own by giving its `PageElements` with the framework's, in an `ElementSets`. For each page,
`builders()` gets the files of the page's folder (`PageFiles`, whose `read()` reads each file
once for the page, though a template builds its elements at each display) and the page's
messages, and returns a `Page\Building\ElementBuilder` per element: its tag, and how it is
built from its attributes (an `AttributeValues`, reading them typed: `int()`, `color('color')`
(white by default), `optionalColor()`, `optionalBackground('bg')` (a `BackgroundColor`, or
`null`), `position()` for `row` and `col`...) and text
(placeholders already replaced). The builder is also told where the element is, a `Placement`:
`build()` places it, e.g. with `$placement->placeByRow($attributes)`, whose `row` is then
relative to the item inside a `<foreach>` (0 by default; when the page is read, the items'
rows aren't known yet: it is on the last row, where an element of any size can be, its own
row checked when the items are drawn), or ignores it for an element that
positions itself (as `<background>`). An element may be anywhere, unless a
`Page\Building\PlacementRule` says where it may be: `placementRules()` gives them, checked when
the page is read, e.g.
`new OncePerPage('signature')` for an element drawn once per page, as `<endkey>`: refused
after another of its tag anywhere in the page, and inside a `<foreach>`. A rule is about a tag, so a set may give one for another set's element; a
rule about a tag that no element has is refused when `PageXmlParser` is built. Another rule
implements `PlacementRule`: its `check()` throws a `PageXmlException` where the element can't
be (`$placement->refuseInLoop()`, `$placement->refuseSecond($tag)`...). `int()` reads a
number from 0, refusing one that is negative or past `PHP_INT_MAX` with its own message.

```php
final readonly class GameElements implements PageElements
{
    public function builders(PageFiles $files, Messages $messages): array
    {
        return [new ScoreBuilder()];   // <score row="3" value="{{game.score}}"/>
    }

    public function placementRules(): array
    {
        return [];   // <score> anywhere, once per item in a <foreach>
    }
}

final readonly class ScoreBuilder implements ElementBuilder
{
    public function tag(): string
    {
        return 'score';
    }

    public function build(AttributeValues $attributes, string $text, Placement $placement): Element
    {
        $attributes = $placement->placeByRow($attributes);

        return new Text('Score: ' . $attributes->required('value'), $attributes->position(), ...);
    }
}

$parser = new PageXmlParser($messages, new ElementSets(new StandardElements(), new GameElements()));
```

The command line reads the pages with the same elements when given a PHP file returning them
(`--elements`, see [Command line](#command-line)). The service's container can require that
file too, so that the set is written once. The command line has no container: the file builds
the set without it, so elements that need services get them some other way (e.g. the file
builds the service's container and gets the set from it, rather than the container requiring
the file):

```php
// config/elements.php
return new ElementSets(new StandardElements(), new GameElements());

// The container (PHP-DI)
PageXmlParser::class => create()->constructor(get(Messages::class), require __DIR__ . '/elements.php'),
```

`ElementSets` takes any number of sets. A service leaves out framework elements by giving them
to `StandardElements`' constructor, or to its `without()` (a new set leaving those out too),
naming them with the `StandardElement` enum: their tags are then unknown elements in its pages.
It replaces one by leaving it out and giving its own element of that tag:

```php
$elements = new ElementSets(
    new StandardElements(StandardElement::Image),   // no framework <image>
    new GameElements(),                             // with its own element of tag 'image'
);
```

Without leaving it out, its `<image>` would take the tag of the framework's, which is refused:
nothing is replaced silently. Given alone, a service's `PageElements` (or an empty
`new ElementSets()`) has none of the framework's elements.

A builder reports what is wrong in the page with a `PageXmlException` or an
`InvalidValueException`, as `Position`, `Span`, `InputField` and `PageFiles::read()` do: the
parser gives it the file and line, as for the framework's elements. Any other exception is a
bug of the builder, and goes through as it is, as does an exception of a variable's own code
(its `__get()`, `__toString()`...) read by a template or a message.

A tag of the format's instructions (`foreach`, `if`, `input`, `form`, `message`) can't be taken by an
element, nor one tag by two elements (e.g. a service's `<text>` with the framework's): building
the `PageXmlParser` then throws a `LogicException`, at boot. For this check, `builders()` is
also called once with a placeholder folder: building the builders must not read the files. The
keys of the array it returns are ignored. The elements of a service aren't in the XML Schema,
which rejects them, and an element it leaves out or replaces is still described there as the
framework's.

### XML Schema

`schema/page.xsd` describes the format as an XML Schema (1.0), for editors to complete and
check pages as they are written. A page points to it with `xsi:noNamespaceSchemaLocation`,
relative to the page, e.g. from a service's `config/pages/`:

```xml
<page type="template"
      xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance"
      xsi:noNamespaceSchemaLocation="../../vendor/remi-san/minipavi-service/schema/page.xsd">
```

`xmllint --noout --schema vendor/remi-san/minipavi-service/schema/page.xsd config/pages/*.xml`
checks pages from the command line. The parser remains the reference: the schema can't
express some of its rules, listed at the top of `page.xsd` (e.g. `<foreach>` or a
placeholder in a static page, or a second `<input>` or `<form>`), and refuses unknown attributes, which
the parser ignores. `tests/Page/Parser/PageXsdTest.php` keeps the two in agreement: when the
format changes, change `page.xsd` with the parser.

## Videotex content

Videotex goes through the framework as a **`Vdt` value**, never as a string: pages display
one (`Page::display()`), responses and `Flow::respond()` take one, and `GatewayResponse` holds
one. Only the gateway (`MiniPaviCliGateway::send()`) turns it into bytes. Text and
Videotex can't be mixed up:

```php
Vdt::text('Déjà vu');                       // text: its accents encoded in G2
Vdt::textLength('Suite…');                  // 8: the characters it shows ("Suite...")
new Vdt("\x0C");                            // raw Videotex
Vdt::line0('Choix inconnu');               // on the status line (MiniPaviCli's writeLine0())
$page->display($terminal)->append(Vdt::line0('Bienvenue'));  // one after the other
Vdt::join($a, $b, $c);
Vdt::attributes(Inversion::Inverse, CharacterSize::DoubleWidth);        // attributes
Vdt::attributes(new TextColor(Color::Red), new BackgroundColor(Color::Blue));  // colours
```

Attributes are typed: `Vdt::attributes()` sets those of `Vdt\Screen\Attribute` (a
`CharacterSize`, `Inversion`, `Underlining`, `Blinking`, `Masking`, a `TextColor` or a
`BackgroundColor`), in the order given, a colour as any other (the background colour applying
from the next delimiter); an attribute's `code()` gives its bytes. `Vdt::attributeIfAny()`
sets an optional one (nothing for `null`), and `Vdt::clearLine()` clears the row from the
cursor (CAN).

A `Vdt` keeps its bytes, and reads them only to play, show or move them (below).

Codes to send as they are have names: `Vdt\Videotex` for Videotex's control codes and
sequences (`CLEAR_LINE`, `CURSOR_OFF`, `RESET_CHARSETS`...; an attribute, colours and sizes
included, is written with its class of `Vdt\Screen\Attribute`, above), and the `Minitel\Keyboard`,
`Minitel\LocalEcho` and `Minitel\Scroll` enums for the sequences configuring the Minitel
(`Keyboard::Lowercase->sequence()`...). A page sends them itself, from the attributes of
`<page>` (see [Page XML format](#page-xml-format)); `Page\Setup::around()` sends them around other
content, drawn in page mode.

They replace MiniPaviCli's global `VDT_*` and `PRO_*` constants, which are only defined once
`MiniPaviCli` is loaded. `Vdt` holds Videotex content, its bytes, and joins it (`join()`,
`append()`). Its constructors encode as MiniPaviCli's Videotex helpers do, without calling
them: `Vdt::text()` (as `toG2()`, except where MiniPavi's emulator shows `toG2()` is wrong:
it sends `Ç` as `ç`, `Vdt::text()` as `Ç`; it never encodes `←`, `ō` and `ā`, nor `÷` and `Ë`,
which `Vdt::text()` sends as the Minitel's; and the letters a Minitel doesn't have, shown as
`_` or `?`, `Vdt::text()` sends as their plain letter, in the same case: `ü` as `u`, `Ù` as
`U`, `ñ` as `n`, `ß` as `ss`, `β` as `b`, `Æ` as `AE`, `Þ` as `TH`; `§`, which it has nothing
like, as `?`. Every Latin-1 letter from `À` to `ÿ` is sent as something a Minitel shows;
the typographic characters as the closest ASCII: `«` `»` `“` `”` `„` as `"`, `‘` as `'`,
`–` `—` as `-`, `…` as `...`, `€` as `EUR`, the narrow no-break space (U+202F) as a space;
and any other character it doesn't have, which `toG2()` sends as it is, or split in two,
shown as `?` and a space, as the one `?` a Minitel shows for it. Every byte `Vdt::text()`
sends is a 7-bit one, so that `Screen` shows what the Minitel shows),
`Vdt::position($position)` (a `Minitel\Position`,
`setPos()`), `Vdt::line0()` (`writeLine0()`), `Vdt::clearScreen()` and
`Vdt::repeat($char, $count)` (`repeatChar()`, up to 64; beyond, as one REP can't count more,
more follow, as the MiniPavi emulator writes them; a count of 1 is the character alone,
without `repeatChar()`'s REP of 0; a count below 1 is an `InvalidValueException`), and
`Vdt::repeatedText($character, $count)` for a character of text, encoded as `Vdt::text()`
does, then repeated (`é` is SS2, its accent and `e`, then REP: the Minitel repeats the
character it showed, a G2 one too); a character not shown in one cell (`ß`, shown as `ss`) is
an `InvalidValueException`, as REP would repeat only the last.

Other classes read Videotex content, e.g. of a `.vdt` file: `Screen::of()` draws it, `Offset`
moves it on the screen, and `ClearScreens` works on its clear screens; `<image>` uses them.
`Compactor` writes it again compactly, for the screen model (`Screen`), as the web view
posts its screen back.

```php
use MiniPaviService\Vdt\Offset;
use MiniPaviService\Vdt\Screen\Screen;
use MiniPaviService\Vdt\Vdt;

$picture = new Vdt(file_get_contents('picture.vdt'));
$moved = (new Offset(8, -2))->apply($picture);   // 8 columns right, 2 rows up (negative: left, up)
echo $moved->toString();                         // the Videotex content
echo Screen::of($moved)->preview();              // the screen, as text
```

- **`new Offset($x, $y)`** moves by a whole screen at most: `x` from -40 to 40, `y` from -24
  to 24 (`ScreenSize::COLS`, `ScreenSize::ROWS`). Further, the content would already be off the
  screen: it throws an `InvalidValueException`.
- **`(new Offset($x, $y))->apply($vdt)`**: Videotex positions are mostly absolute, but text also flows from cell
  to cell and wraps at column 40, so the content is played on a simulated screen (`Vdt\Playing\Player`) rather than
  having its positions patched. Characters that end up off the screen are dropped instead of
  wrapping onto the next row. A double-width or double-size character moved into column 40 is
  written there, where the Minitel shows its left half. The Minitel can't show a right half on
  its own: a wide character with only its right half left in column 1 is written as a space
  one column wide (at normal width, or double height for double size), with its attributes, as
  a delimiter when it is one. For a space that is what it shows; for another character, its
  background (or its colour, inverted) without its glyph. A wide space in column 40 (where its
  left half shows) moved left is written one column wide too, and another character there is
  written whole. A CAN in double width or double size, whose spaces run on over the
  next row, is written as those spaces, each where it is moved to. A REP before any
  character, which repeats the character printed before the content (see `Screen::of()`), is
  written as a REP too, after the zone attributes waiting for it, so that it shows that
  character as the original does, whatever it is. It is moved as the space that stands in for
  it is: a wide one with only its right half left in column 1, or with its left half in
  column 40 moved left, is written one column wide, still with REP, as a space written there
  would be what REP repeats next. The cursor is positioned
  again where needed, with the current attributes (character set, colors, size...), which a
  positioning resets. Row 0, the status line, is not moved. Content scrolling in roll mode is
  moved as drawn, each character written where it is drawn: a Minitel scrolls the whole
  screen, not the part the content is moved to, so a scroll isn't moved with it. A double-height or double-size
  character moved onto row 1, where the Minitel discards `ESC M` and `ESC O`, is written
  without them: at normal size, or double width for double size, in the columns it had. One
  moved down so that its bottom row goes off the screen, leaving its top half alone on row 24,
  can't be shown there, as the Minitel draws a tall character from its bottom row: that top
  half is written as a space at normal height (double width for double size), with its
  attributes, as a delimiter when it is one (a tall CAN's spaces too). For a space that is
  what it shows, but for its zone's underline, which the Minitel draws in a tall cell's
  bottom half only; for another character, its background (or its colour, inverted) without
  its glyph, and a zone can start again in it, as in a space. Text
  keeps its zone (see `Screen::of()`): its background colour, masking and underline are sent
  only before its delimiter (with `ESC Z` or `ESC Y` when none of them changes), never with a
  text character, and a space that would otherwise lose its zone (its delimiter went off the
  screen) is written as a delimiter of its zone. That space isn't underlined, as a delimiter
  isn't. Text moved to column 1 has no column left before it for its delimiter: where its
  zone shows a background colour or masking, the character in column 1 gives its place up to
  a delimiter of that zone, as wide and as high as it is, so that the rest of the row
  shows the zone; the character is lost, and that cell isn't underlined. A tall one's halves
  each show the zone of their row: one tall delimiter when both rows show the same, otherwise
  a delimiter at normal height over each half whose row needs one, and a space in the other.
  Text moved to column 1 in a zone that is only underlined keeps its characters, and is not
  underlined up to the next space, which starts the zone again. That zone is the one the
  columns going off the screen leave once the screen is drawn (up to the clear screen that
  erases it, or the end), and that space the first text space showing it then, the right
  half of a wide character left in column 1, or the top half of a tall one alone on row 24,
  as each is written as a space, so that what is drawn there later doesn't erase it: a delimiter drawn
  over later (e.g. CAN's, with a background colour waiting, then text over it) starts no zone,
  and is written as a space, while one drawn after the cells it colours does. A
  double-height or double-size cell is on the row above too: a tall delimiter whose top half
  still shows there is written, even when its bottom half is drawn over (a double-height
  CAN's first space too); and where the zone starts again in a tall space whose top
  half shows another zone, the space is written as drawn, then a delimiter at normal height
  over its bottom half (`ESC L`, or `ESC N` for
  double size, and back to `ESC M` or `ESC O` after it), which leaves that top half as it
  shows. The zone of the row above may start again in such a top half too: once the tall
  space is written, a delimiter at normal height is written over its top half (one column
  wide for a double-size space whose right half only stays on the screen), which leaves its
  bottom half as it shows.
- **`ClearScreens`**: `removed($vdt)` is the same content without its clear screens (FF), to
  draw it over other content.
- **`Compactor`**: `compact($vdt)` writes the content again from what its screen still shows,
  each character once in the order drawn (one FF at most, after what still shows on row 0,
  which FF doesn't clear), then puts the cursor back as the content leaves it: its position
  (and, on row 0, where LF takes it back), its attributes and character set, and the zone
  attributes waiting for a delimiter; the last character drawn is drawn last, for a REP after
  it. It draws the same screen as the content in the screen model (`Screen::of()`, what the
  web view shows), as does any content appended to it, and its size is bounded by the
  screen, not by what drew it. In roll mode, what scrolled is written where the screen
  shows it, and the scrolling mode set once the cursor is put back. While the screen shows
  half a tall character a scroll split (its top half scrolled off row 1, its bottom half
  off row 24, or a character on row 1 whose top half is on row 0), which a Minitel can't
  draw on its own, or once a scroll took off the screen the last character drawn, which a
  REP after it would draw again, the characters are written where they were drawn instead,
  then scrolled as they were (LF on row 24, VT on row 1, in roll mode set for these only):
  as far up and down as the screen scrolled after each, which splits or takes off what it
  did, then to where it is. That is still bounded by the screen, but not by about a
  screen's worth: each character drawn at another scroll costs the scrolls to it (the roll
  mode set, a positioning, up to 23 LF or VT, page mode set again), so a full screen drawn
  a character per scroll can take about 32 KB, where written as it shows it takes about
  1 KB. It is not for content sent to a Minitel: of the bytes sent as
  they are, which the screen model doesn't draw, it keeps only the last cursor visibility
  (CON or COF) and scrolling (`Minitel\Scroll`), so that the modes a response after it is
  drawn in on a Minitel stay the same; the other PRO sequences, the whole screen and row
  attributes (`ESC #`) and the redefined characters (DRCS) are left out. The
  cursor can only be put back by drawing when it is in a masked or underlined zone (the next
  delimiter keeps them), or on row 0 coming from one: the content after the last point where
  it isn't is kept as it is, which lasts until the next positioning, as does a sequence the
  content's end cuts (the Minitel completes it with what it is sent next).
- **`Screen::of($vdt)`**: the `Screen` drawn by the content: a `Cell` (character,
  attributes, and the `Part` of the character the cell shows) or `null` per row and column.
  `line($row)` and `text()` give the text of a row and of the screen, G2 characters decoded
  as a Minitel shows them (`é`, `£`, `½`, `Œ`...; `Cell::text()`), and the G0 characters it
  draws otherwise than in ASCII as the closest character (checked in MiniPavi's emulator):
  `0x5E` as `↑`, `0x60` (a middle `<line>`) as `─`, `0x7B` as `▏`, `0x7D` as `▕`,
  `0x7E` (a bottom `<line>`) as `▔` and `0x7F` as `█` (`0x5F`, a top `<line>`, is `_`, and
  `0x7C` `|`). The error character, `SUB` (0x1A), reads as `0x7F` does, `█`, as the
  emulator prints it and the HTML preview draws it (`#` in mosaic, as any mosaic cell with
  pixels). `preview()` gives the same rows framed and numbered, to read in a terminal.
  `SYN` (0x16) starts a G2 character as `SS2` (0x19) does, as on a Minitel. An accent
  (`SS2`, then grave, acute, circumflex, diaeresis or cedilla) takes the byte after it,
  whatever it is: a letter the Minitel has with that accent (`é`, not `á` or `ü`), or `_`
  otherwise, as for a G2 code it doesn't have (`ß`, `§`); a G2 character cut at the end of
  the content draws nothing. As on a Minitel, a positioning (`US`) outside the screen (to a
  row other than 0 to 24, or a column other than 1 to 40) is ignored, the cursor and its
  attributes staying as they were; in digits (`US`, then `0`, `1` or `2` and a digit), a
  positioning gives the row, the cursor in column 1 (`US 0 5` is row 5). `ESC M` (double
  height) and `ESC O` (double size) received on rows 0 and 1 are discarded, and `ESC N`
  (double width) on row 0 (checked in MiniPavi's emulator), the size staying as it
  was; a double height already set when a cursor move (LF, VT) brings the cursor onto row 1
  is kept, the character drawn over row 0. A tall text character (double height or double
  size) wrapping at the end of a row goes 2 rows down, cycling through rows 1 to 24 (24 to
  2, 23 to 1), and the text carries on along that row; a move right (HT) from column 40 goes
  1 row down, as BS, LF and VT move 1 row. That is page mode, in which content starts, as a
  Minitel does. In roll mode (`ESC : i C`, `Minitel\Scroll::On`, until `ESC : j C`), a
  move down past row 24 (LF, HT from column 40, text wrapping, 2 rows for a tall
  character) scrolls the screen up instead, a row for each row it moves past it, the cursor
  staying on row 24, and a move up before row 1 (VT, BS from column 1) scrolls it down, the
  cursor staying on row 1, as MiniPavi's emulator does (`decoder.js`, `moveCursor()`;
  `vram.js`, `scroll()`): rows 1 to 24 move with what they show, their zones too, the row
  scrolled off is lost, the one coming in is empty, and row 0 stays. A tall character
  crossing the row lost loses that half (its top half when row 1 scrolls off). A CAN
  doesn't scroll, as in page mode, and a clear screen keeps the mode. On the status row (row 0), as on a Minitel
  (checked in MiniPavi's emulator), `VT` is ignored and `BS` stays on it (from column 1
  to column 40), while `LF`, and `HT` from column 40, go back to where the cursor was, with
  its attributes, when a positioning (`US`) brought it onto row 0; a positioning made on row
  0 keeps that row's position instead, so `LF` then goes back onto row 0. SO and SI set the
  size back to normal and turn off inverse video and separated mosaic, SO also underline; a
  size (`ESC L` to `ESC O`) or inverse video (`ESC ]`) received in mosaic is discarded:
  mosaic characters are never tall, wide or inverse. Underline, background colour and
  masking are zone attributes in text (checked in MiniPavi's emulator): `ESC Z`
  and `ESC Y`, `ESC P` to `ESC W`, `ESC X` and `ESC _` wait for a delimiter, a space drawn
  while a zone attribute waits. The delimiter starts a zone along its row, over what is
  already there too: its background and underline up to the next delimiter, mosaic or empty
  cell (black from column 1 and after an empty cell; the text after a mosaic cell on its
  background), its masking up to the next delimiter, mosaic and empty cells included. The
  delimiter itself is on the zone's background, not underlined. A tall character (double
  height or double size) is drawn on the row above too, where its top half is (row 0 above
  row 1), over what was there and on that row's zone (checked in MiniPavi's emulator):
  each cell it covers has the character, its `Part` saying which half (or, in double size,
  quarter) it shows, so `line()` gives a tall character on both of its rows, as a wide one
  in both of its columns. A double-width character in column 40 shows its left half there. A
  tall delimiter starts its zone along that row as well: `ESC M`, `ESC T` and a space on row
  6 colour the text after it on row 5, up to the next delimiter, mosaic or empty cell. Tall
  text is text there: it carries that row's zone on over the empty or mosaic cell it covers,
  and ends the zone of a delimiter it covers. To colour or underline text, write the
  attribute, a space, then the text (as `Page\Display\Key` does): `ESC T` then `AB` draws
  `AB` on black. A positioning drops what waits, and SO ends the underline and applies the
  background colour waiting. In mosaic, the background colour applies at once, and masking
  waits too; a delimiter with no background colour waiting takes the last one applied. CAN
  clears with spaces, so while a zone attribute waits, the first one is a delimiter:
  `ESC T`, CAN colours the rest of the row, but text written then over its first column
  draws over the delimiter, and the row is black. As on a Minitel (checked in MiniPavi's
  emulator), CAN prints a space in the cursor's attributes for each column from the
  cursor's to the last, the cursor staying where it is: in double height they clear the row
  above too (a delimiter starting its zone there as well); in double width they are two
  columns wide, so they run on over the next row (two rows down in double size), as text
  wraps: `ESC N`, `AB` and CAN clear the rest of the row, then columns 1 to 36 of the next
  one. CAN's spaces are then the last character drawn, which REP repeats from where CAN left
  the cursor (checked in MiniPavi's emulator): `AB`, CAN, two BS and REP twice draw two
  spaces over `AB`. Before any character, REP repeats the last character the Minitel printed
  before the content: the gateway's PIN on a service's first page, or the previous page's last
  character, which can't be known from the content; a space stands in for it, in the cursor's
  attributes (a delimiter while a zone attribute waits). A mosaic character uses up nothing that waits. Each `Cell` has the background,
  masking and (in text) underline its zone shows, which `HtmlRenderer` draws.
- **`Vdt\Playing\Player::play($vdt, $listener)`** (internal, what `Screen::of()` and `Offset` are
  built on): plays the content on the simulated screen, telling a `ScreenListener` each
  character (`glyph()`, with its row, column, width and attributes), each delimiter
  (`delimiter()`, with the `Screen\Zone` it starts), each CAN (`clearLine()`, with the zone
  its first space starts if it is a delimiter; in double width or double size, whose spaces
  run on over the next row, each space as drawn instead), each repetition of a REP before any
  character (`priorCharacter()`: the character printed before the content, which can't be
  known; a `StandInSpace` draws the space that stands in for it), each FF (`clear()`) and
  the bytes sent as they are (`raw()`). Each `Playing\Token\Token` the content is cut into plays what it
  does on the cursor, or with the `Pen` that draws and tells the listener. An attribute
  (ESC and a byte) is a `Screen\Attribute\Attribute` (`TextColor`, `BackgroundColor`,
  `CharacterSize`, `Blinking`, `Masking`, `Underlining` or `Inversion`), which knows what it
  does: where the Minitel discards it, whether it waits for a delimiter, and what it sets in
  the cell's `Screen\Attributes`. `Screen\ScreenCells::of()` collects the cells of
  `Screen::of()`, `Screen\ShownScreens::of()` what each screen the content draws shows once
  drawn (up to each clear screen, then the end), which `Vdt\Writing\OffsetWriter::write()` reads
  before writing the content moved by `Offset`: each listens to one content, built by that
  static method only.

`bin/minipavi vdt-offset` does the same from the command line (see [Command line](#command-line)).

## Command line

`bin/minipavi` is the framework's command line, built with `symfony/console`: Composer installs
it in a service as `vendor/bin/minipavi` (`minipavi list` lists its commands, `minipavi help
<command>` describes one). The commands reading pages read them as the service does, given:

- `--messages <messages.xml>`: the service's messages, over the framework's (a page's
  `<message>` must be one of them); without it, the framework's only;
- `--elements <elements.php>`: a PHP file returning all the display elements of the pages,
  the `PageElements` the service gives `PageXmlParser` (see
  [Elements of a service](#elements-of-a-service)), the framework's included if it keeps them;
  without it, the framework's (`StandardElements`). The file is run with the service's
  autoloader. The command fails if it can't be read, doesn't return a `PageElements`, or
  gives two elements of one tag.

```sh
vendor/bin/minipavi lint --messages config/messages.xml \
  --elements config/elements.php config                                # every page, for CI
vendor/bin/minipavi preview config/pages/games.xml games.json          # the screen of a page
vendor/bin/minipavi vdt-offset --preview -- images/background.vdt 8 -2 # move a Videotex page
```

- **`lint [--messages <messages.xml>] [--elements <elements.php>] <path>...`** parses every
  page (XML file whose root is `<page>`) of the files and folders given, with their
  subfolders, as the service does: other XML files are skipped. Each error is printed with its
  file and line, and the command exits with 1 on an error, or if it found no page.
  [The skeleton](https://github.com/remi-san/minipavi-service-skeleton) runs it with
  `composer lint`, in CI.
- **`preview [--messages <messages.xml>] [--elements <elements.php>] <page.xml> [<data.json>]`**
  prints the screen a page draws, as text (`Screen::preview()`): a template with the variables
  of a JSON object (e.g. `{"games": [{"name": "Rocket Rescue"}]}`).
- **`vdt-offset [--preview] <input.vdt> <x> <y> [<output.vdt>]`** moves the content of a
  Videotex page by `x` columns and `y` rows (negative: left, up), with `Offset` (see
  [Videotex content](#videotex-content)), a whole screen at most (`x` from -40 to 40, `y`
  from -24 to 24, or it fails): to the output file, or the standard output; input `-`
  reads the standard input. `--preview` prints the screen as text, before and after: with an
  output file, the file is written too; without one, only the preview is printed, not the
  moved page. A negative number would be read as an option: put `--` before the arguments
  (`vdt-offset -- background.vdt 8 -2`).

Exit codes: 0 on success, 1 when the command fails (an error in a page, a file it can't read
or write, a wrong command line). The commands are Symfony `Command`s, in `Cli\`.

## Developing the framework

The code is checked with [Mago](https://mago.carthage.software) (`mago.toml`): its formatter
(PER Coding Style, 120 columns, one import per `use`), its linter and static analyzer,
which fail on any issue, notes included, and its guard, which checks the layers'
dependencies: a namespace uses only the layers and libraries its rule permits. `mago.toml`
says why each rule turned off or ignored is, the ignored ones only in the files where they
occur. There is no baseline of known issues: a rule is turned on with its issues fixed. (A
baseline brought back would need `--fail-on-out-of-sync-baseline` in `composer analyse` again,
so that its stale entries fail.)
Mago is pinned to an exact version in `composer.json` (`require-dev`), so that every install,
local or in CI, checks the code the same way: a new release can change the formatting or
report new issues. It is upgraded in its own change, with what the new version reports fixed.
`composer.lock` isn't committed, and `composer install` keeps the version a local lock has:
after the pinned version changes, run `composer update carthage-software/mago` to get it.
`stubs/MiniPaviCli.php` gives the types `MiniPaviCli` doesn't declare (a patch of the library's
class). Every file has `declare(strict_types=1)`.

```sh
composer install    # once, in this folder: development tools in vendor/
composer update carthage-software/mago  # after the pinned Mago version changes
composer cs         # checks the formatting
composer cs-fix     # formats the code
composer analyse    # linter, static analysis and layers (mago lint, mago analyze, mago guard)
composer test       # tests (PHPUnit, tests/)
composer coverage   # tests with coverage, as text and in coverage.xml (needs pcov or Xdebug)
composer mutation   # mutation testing (Infection, needs pcov or Xdebug), logs in build/infection/
```

`composer coverage` fails when the tests cover less than 99% of the lines of `src/`
(`tools/coverage-minimum.php` reads it from `coverage.xml`). The minimum is fixed: neither
raised as tests are added nor lowered to let a change through. A line counts as covered only
when the tests of its class run it: each test class names, with `#[CoversClass]`, the class
it tests and those it tests through it (the parts of the Videotex engine for the screen
tests, those of the page parser for its tests), and PHPUnit fails a test class that names
none (`requireCoverageMetadata` in `phpunit.xml.dist`).

Coverage says which code the tests run, not whether they would notice it being wrong:
`composer mutation` ([Infection](https://infection.github.io), `infection.json5`) changes
the code of `src/` in small ways (mutants), and runs the tests that cover each one. A mutant
the tests don't notice (escaped, listed in `build/infection/infection.log`) is a test missing,
or code nothing needs. It gives the Mutation Score Indicator (MSI, the share of mutants
noticed) and the covered MSI (among the mutants of covered code), and fails when either is
below its minimum in `infection.json5`, fixed at 95%. CI runs it on the pull requests and
the pushes to `main` that change code: any file but the docs (`README.md`), the Claude files
(`CLAUDE.md`, `.claude/`), and those neither Infection nor the tests read (`bin/`, `tools/`,
`stubs/`, `mago.toml`, `composer-require-checker.json`, `.github/dependabot.yml`,
`.gitignore`). It runs the tests without `UPDATE_GOLDEN`, so it never writes the golden files.

Tests are in `tests/`, with their files in `tests/fixtures/`. Pages are checked through the
screen they draw (`Screen::preview()`). `Offset` is checked in two ways: against the
property that the moved screen is the original one moved, and byte for byte against golden
files (`tests/fixtures/vdt/*.offset_*.vdt`). Run `UPDATE_GOLDEN=1 composer test` to rewrite
the golden files after an intended change.

A new display element of the framework is a `Page\Building\ElementBuilder` (see
[Elements of a service](#elements-of-a-service)): a case of the `StandardElement` enum, whose
value is its tag, and its builder in `StandardElement::builder()` (whose `tag()` returns that
value), with its rules, if any, in `StandardElement::placementRules()`; then the XML Schema
(`schema/page.xsd`) and the [Page XML format](#page-xml-format)
above.
The other tags (`<input>`, `<form>`, `<foreach>`, `<if>`, `<message>`) each have their
`Page\Parser\Tag\TagParser`, by tag in `NodesParser::standard()`, which reads the children
of an element with them, and gives the nodes and the command reading the page's `<input>`
or `<form>` (`ParsedNodes`).

GitHub Actions runs the three checks on PHP 8.2, 8.3, 8.4 and 8.5 for every change to the
framework, and the coverage (with its minimum) and the mutation testing (its MSI in the job's
summary, with its minimum, when the change touches code) on PHP 8.4. It also checks, on PHP
8.4, that `composer.json` declares every PHP extension and library the code uses
([ComposerRequireChecker](https://github.com/maglnet/ComposerRequireChecker), configured in
`composer-require-checker.json`, which allows PHPUnit's `Assert`: `Testing\ServiceTester`
only suggests PHPUnit, and says so when it is missing). The workflow's actions are pinned to
a commit, their version in a comment, as a tag can be moved: Dependabot updates them
(`.github/dependabot.yml`).
