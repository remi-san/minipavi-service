# Controllers

A controller runs a screen of the service: it gets a `Request`, and returns a `Response`.
Each is the controller of a route, added to the router in `public/index.php` (see
[Writing a service](service.md)), and usually shows a [page](pages.md).

## Requests

**A `Controller`** runs on a `Request` and returns a `Response`. The request carries (as public readonly properties) and derives (as methods):
- `$state` and `$parameters`: what the controller's previous response asked to keep,
  from one request of the gateway to the next, typed as the controller declares them (see
  [Typed state and parameters](#typed-state-and-parameters)): a case of its `State` enum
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
  ESP32 or Minimit adapter, whose function keys need Shift) and `isTelnetOrPhone()`. It is
  what the request claims, as `$content` is, so it isn't for access control (see
  [The context and its secret](service.md#the-context-and-its-secret)).

## Responses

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

## `AbstractController`

**`AbstractController`** runs the method of the request's state, so a controller only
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

## What the user types

**What the user types** is read through the page, as `Minitel\InputValues`:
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

## Pagination


### `PaginatedController`

**`PaginatedController`** shows the items of a `PaginatedList` one page at a time: Suite
and Retour change page, with "Première page" / "Dernière page" on line 0 at the ends
(`FrameworkMessage::FirstPage`, `LastPage`: see [Messages](messages.md)), Répétition redraws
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
- the number of items per page (at least 1): as many as the page has room for. Fewer
  throws an `InvalidValueException` when the controller is built, not when a user opens the
  list.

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

### `Paginator`

**`Paginator`** (`new Paginator($itemCount, $perPage, $index)`) is a page of `$itemCount`
items, `$perPage` at a time (immutable; there is always one page, empty without items, and an
index out of the pages is kept within them). It throws an `InvalidValueException` for a
negative item count, or fewer than one item per page. What it offers:

| Property or method | Gives |
|---|---|
| `offset()`, `$perPage` | what to retrieve for the page (e.g. `LIMIT` / `OFFSET` of a query) |
| `slice($items)` | the page's items, out of a list of all of them |
| `$index`, `number()` | the page, from 0 (what `PageParameters` keeps) and from 1 (what the user sees) |
| `$itemCount`, `pageCount()`, `itemCountOnPage()` | the number of items, of pages, and of items on this one |
| `firstItem()`, `lastItem()` | the numbers of its first and last items, from 1 (0 without items) |
| `isFirst()`, `isLast()`, `next()`, `previous()`, `at($index)` | where it is, and the pages around it (`next()` and `previous()`: null at the ends) |
| `toArray()` | the variables of a template: `page`, `pageCount`, `itemCount`, `perPage`, `firstItem`, `lastItem` |
| `Paginator::checkPerPage($perPage)` | refuses fewer than one item per page (`InvalidValueException`), for a class building paginators to check it when it is built |

## Typed state and parameters

What a controller keeps is typed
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
`'true'`/`'false'` to a bool), and give the default for anything else. A name made of digits
(`'2024'`, from a year or an identifier) is read like any other; in `toArray()`, PHP makes it
an int key.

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
(see [`Service`](service.md#service)).

## Keys

- `Minitel\ConnectionCode` names the connection codes of `Request::$key` (`CNX`,
  `DIRECTCNX`, `FIN`, and the start of background calls, `BGCALL-WM-`): `ConnectionCode::of($key)`,
  `Request::connectionCode()`, or `GatewayRequest::$key`.
- A `Minitel\Key` tells a `Minitel\KeyHandler` what happened, through the handler's method for
  it (`$key->handleWith($handler)`): `pressed(FunctionKey)`, `connected(ConnectionCode)`
  (`Connect` or `DirectConnect`), `disconnected()` or `calledInBackground()`. `Service` serves a
  request this way, and `Request::functionKey()` and `connectionCode()` read the key this way:
  code that does something different for each kind of key implements a `KeyHandler`, rather
  than asking the key which kind it is.
