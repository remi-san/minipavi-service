# Writing a service

How a service is put together and run: its entry point, the `KernelBuilder` wiring it, the
HTTP layer, the clients the gateway and browsers go through, the context and its secret, and
the `Service` itself. The screens it runs are [controllers](controllers.md), showing
[pages](pages.md).

## `public/index.php`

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

## `KernelBuilder`

**`Http\KernelBuilder`** builds the `Kernel` with the framework's wiring, described below:
a `Service` for the router and messages, run through its clients (`ServiceClient`s, each a
client with the requests it is for): the gateway's requests with `MiniPaviClient`
(`ServiceClient::gateway()`), browsers asking for `/web` (next to the script) with `HtmlClient`
(`ServiceClient::web()`, which also serves the font of its pages at its own URL); the others are sent to the emulator (`EmulatorRedirect`); the URLs are computed by `WithUrls`, the request created with
`nyholm/psr7-server`. It is immutable: each `with...()` gives a builder changing one thing.
The context has no default: `build()` throws a `\LogicException` unless the service gives
one of these two (the last one given is used):
- `withContextKey()`: the key signing the context (`HmacContextSigner`); `''` is no key,
  and one under 32 bytes is logged with a warning (see below);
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
- `withoutClient()`: takes the client of this name out, with its resources (e.g.
  `withoutClient('web')`: neither `/web` nor its font is served, browsers asking for them
  are sent to the emulator), for a service only for the Minitel (see the cost of the web
  client under [`HtmlClient`](#htmlclient)); a name no client has (misspelt, or already
  taken out) throws an `InvalidValueException`, rather than leave it served. A client given
  again after it (`withClient()`, `withFont()`) is tried last;
- `withContextLifetime()`: the seconds a signed context is valid for (default: 4 hours,
  `HmacContextSigner::LIFETIME`, see below); under a second or over a year
  (`HmacContextSigner::MAX_LIFETIME`, 366 days), with a key, makes `build()` throw an
  `InvalidValueException`;
- `withMaxPageChanges()`: the page changes allowed in one request (default: 10, see below;
  0 forbids them; a negative number makes `build()` throw an `InvalidValueException`);
- `withFont()`: the TrueType font of the HTML client's screen (default: the framework's
  Minitel font, `HtmlFont::MINITEL_FONT`): it replaces the `web` client with
  `ServiceClient::web()` with this font, served at the same URL (and gives it back, if it
  was taken out with `withoutClient()`); a file that can't be read throws an
  `InvalidValueException` there, rather than on each browser's request.

`buildService()` gives the `Service` the `Kernel` runs, wired the same way, and the
`ContextSerializer` of its contexts (a `WiredService`), to run it without HTTP (e.g. a
functional test, as `ServiceTester` does, or a worker): it needs no URL of the service, and
throws like `build()` without a key nor `withUnsignedContext()`. `build()` is built on it.

A service needing another wiring builds the `Kernel` itself, from the classes below.

## Lazy controllers

**Lazy controllers:** a service with many screens shouldn't build every controller, and parse
every page, on each request. With a dependency injection container such as PHP-DI, define
the controllers as lazy: the router gets proxies, and a controller is only built when its
route runs (PHP 8.4's native lazy objects, which keep controllers `final`). See the
definitions in the `config/container.php` of [the skeleton](https://github.com/remi-san/minipavi-service-skeleton),
whose `KernelBuilder` gets the `Router`:

```php
return [
    // ... the KernelBuilder, the Messages, the PageXmlParser
    'page.home' => factory([PageXmlParser::class, 'parseFile'])->parameter('file', "{$config}/pages/home.xml"),
    'controller.home' => create(HomeController::class)->constructor(get('page.home'))->lazy(),
    RouterBuilder::class => create()
        ->constructor(HomeController::NAME)
        ->method('addRoute', HomeController::NAME, get('controller.home')),
    Router::class => factory([RouterBuilder::class, 'build']),
];
```

## `Kernel`

**`Kernel`** is what `public/index.php` runs (`run()`), and where the globals are read: it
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

## The service's URLs: `WithUrls`

**`WithUrls`** computes the service's URLs for the request once, with **`RequestUrl`**, and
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

## Who handles a request: `Dispatcher`

**`Dispatch\Dispatcher`** decides who the HTTP request is for: the first of its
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

## Running the service through a client: `ServiceRunner`

**`ServiceRunner`** runs the service for an HTTP request, through a client
(`Client\Client`) translating between HTTP and the service's values: the
client reads the HTTP request into a **`Client\ClientExchange`** (`exchange()`), whose
`request()` the service responds to, and whose `respond()` turns the `GatewayResponse` into the
HTTP response; `respond()` is given the service too (a `Gateway\Responder`, which `Service`
is), for a client calling it again where it does what the gateway would (`HtmlClient`, a call
to the service at once). What the client needs to respond, besides what the service gets (the service's
URL, the page `HtmlClient`'s browser showed), stays in the exchange. A request that can't be
read gets an error as its response (see `Service`), through the client's `unreadable()` exchange
(logged as a warning, `Request refused`, when the client refuses it as one anyone can send: a
body posted as the gateway's that isn't JSON, `UnreadableGatewayRequestException`, or a page the
web client refuses, below);
nothing to respond to (a disconnection, a background call of the
gateway) is a `204`, and a
response the client can't give (or an `unreadable()` exchange it can't give) a `500` (logged
as critical).

## The context and its secret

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
`Gateway\RefusedRequestException`, as are a gateway's request that isn't JSON and a page the
web client refuses, below). Each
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
**Give it 32 bytes or more** (`HmacContextSigner::MIN_KEY_LENGTH`, the length of SHA-256's
output), random: anyone who has one signed context can try keys offline until one signs it,
then sign any context. A shorter key still signs it, but `build()` logs a warning (*The key
signing the context is under 32 bytes: it can be guessed*). The key is used as given, not
decoded: `openssl rand -base64 32` gives 44 characters.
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
quotas) belongs in the service's own storage.
**Nor is the terminal checked**: the request's `Terminal` (`$request->terminal`, its
`$remoteAddr`, `isAdapter()` and `isTelnetOrPhone()`) is what the request claims. A request
is the gateway's when its `User-Agent` names `MiniPAVI` (`FromMiniPaviGateway`, see
[`Dispatcher`](#who-handles-a-request-dispatcher)), and its terminal is read from its body as
posted (`PAVI.remoteAddr`, `typesocket`, `versionminitel`): MiniPavi doesn't authenticate
the gateway to the services, so anyone can post a request with `User-Agent: MiniPAVI` and
any address. Use it to display a page for the terminal, or to show the address, not for
access control (banning, rate-limiting or allow-listing users by address), unless the
operator lets only the gateway reach the service (a firewall or a reverse proxy letting its
address alone through), which the framework doesn't do.

## Clients

Two clients:

### `MiniPaviClient`

**`MiniPaviClient`** (in `Client\MiniPavi\`), for the MiniPavi gateway, through a **`MiniPaviGateway`**, which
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

### `HtmlClient`

**`HtmlClient`** (in `Client\Html\`), for a browser: it shows the service's screen as an HTML page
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
  each key, in roll mode too (see [`Compactor`](videotex.md)). The page's screen, input
  and context come back with the key as the client's state (`HtmlPageState`). A browser
  can post anything there, so each is read with a bound (`PostedBound`): the context up to
  256,000 bytes (`HtmlForm::MAX_POSTED_CONTEXT_BYTES`: the 64,000 characters a response's
  context may have, `GatewayResponse::MAX_CONTEXT_LENGTH`, of 4 bytes at most in UTF-8),
  and the others up to 32 KB (`HtmlForm::MAX_POSTED_BYTES`): the screen's Videotex (its
  base64 isn't decoded beyond that of 32 KB), the input's JSON, and the lines typed all
  together, which are also no more than an input has (30, a form's fields at most,
  `InputForm::MAX_FIELDS`). The screen is bounded
  by what it draws too, as it is played again to draw the next page: no more than 32,768
  cells (`HtmlForm::MAX_POSTED_CELLS`, `DrawingLimit`), each character, repetition of a
  REP and space of a CAN counted, as a REP draws up to 63 characters and a CAN up to 40
  spaces in 2 bytes; text of 32 KB is read. A screen with a byte from 0x80, which no page
  sends (`new Vdt()` refuses it), is refused too. A real page posts far less: about a
  screen's worth, as it is written again. In roll mode, a screen showing half a tall
  character a scroll split is written with the scrolls between its characters: a few
  bytes a scrolled row in use, but a screen contrived to scroll before each of its
  characters can take about 32 KB, and so be refused.

**The web client is open to any browser**, outside the gateway: without its inactivity
timeout, and with an empty `Terminal`. Each post costs the service before a controller
runs: bounding, compacting and drawing a posted screen of 32 KB took up to 0.55 s and about
9 MB on a developer's machine (in roll mode, with double height and line feeds; 0.36 s for
plain text). A service only for the Minitel takes it out
(`KernelBuilder::withoutClient('web')`, see [`KernelBuilder`](#kernelbuilder)).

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

## The emulator: `EmulatorRedirect`

**`EmulatorRedirect`** sends other browsers to an emulator that opens the service
(`EmulatorConfig`): with an emulator configured (`EMULATOR_URL`, the local stack), that
emulator and the gateway `GATEWAY_URL`, which reaches the service at
`SERVICES_INTERNAL_HOST`; otherwise (a public server), the minipavi.fr emulator (HTTPS) and
gateway (WSS), with the URL the browser asked for. `EmulatorConfig::fromValues()` takes those
values, read from the environment in the service's container.

## `Service`

**`Service`** responds to a request of the gateway, without I/O:
`$service->handle(GatewayRequest): ?GatewayResponse` (null for a disconnection or a
background call of the gateway, `BGCALL-WM-...`, which have nothing to respond to). The
request's key says how it is served (`Key::handleWith()`): a connection starts a new
session, at the default route, and a function key (or a key the framework doesn't know)
continues the user's. It runs the requests in its `Core\Sessions`
(`new Service(new Sessions($serializer, $router), $messages)`), which start a new session
or restore the `Context` the gateway sends back, and runs the controller of the current route
until a response responds to the gateway. `Service` owns the context: a response says, through
a `Flow` (see [Responses](controllers.md#responses)), the state and parameters its controller keeps and what comes next. A context without route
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
[Messages](messages.md)): their next function key starts again at the default route.

## Gateway requests and responses

**`GatewayRequest`** is what the gateway sends: `key` (a `Minitel\Key`: a `FunctionKey` or a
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

## Logging

`Service`, `ServiceRunner`, `Dispatcher` and `EmulatorRedirect` take an optional PSR-3 logger (`KernelBuilder::withLogger()` gives it to all of them, each logger given; e.g.
Monolog, with its `ErrorLogHandler` for PHP's error log, as [the skeleton](https://github.com/remi-san/minipavi-service-skeleton) does) and log
connections, disconnections and browsers sent to the emulator at info level, the handler
of each request at debug level, a refused request (a context forged, expired or unreadable, a
gateway's request that isn't JSON or a page the web client refuses, which anyone can send) and
a context at a route the service doesn't have at warning level, and errors at error level, a
request that can't be read otherwise included. Each message is always the
same, what varies being in its context (the exception, the function key, the route...), so that
a log analyzer can group them:
`new Service($sessions, $messages, $logger)`, `new ServiceRunner($service, $client, $logger)`,
`new Dispatcher($handlers, $fallback, $logger)`, `new EmulatorRedirect($emulator, $logger)`.
Without one, nothing is logged.
