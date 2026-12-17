# Testing a service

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
  exception with its error message (see [`Service`](service.md#service)), which a test would only find on the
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
`public/index.php`, from the same wiring: [the skeleton](https://github.com/remi-san/minipavi-service-skeleton) builds it once, in its container
(`config/container.php`), from which its `public/index.php` takes it and adds its logger, and
its `tests/` take it and add `withUnsignedContext()`, so that they need no `CONTEXT_SECRET`.
