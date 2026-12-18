# Contributing

For working on the framework itself: its layers, its checks, its tests and its CI. To write a
service with it, read [the documentation](docs/README.md). How issues, branches, commits and
pull requests are handled is in [`CLAUDE.md`](CLAUDE.md) ("Workflow for fixing an issue",
"Commit messages", "Checking a change").
A vulnerability isn't reported in an issue or a pull request, but privately: see
[`SECURITY.md`](SECURITY.md).

## Layers and namespaces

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
| `MiniPaviService` | the `Controller` and `Page` interfaces, the `MiniPaviServiceException` every error of the framework implements (see [Errors](docs/errors.md#errors)), and the `InvalidValueException` of a value the framework can't take (e.g. a `Position` off the screen) |
| `Core\` | the runtime: `Service` and its `Sessions`, `RequestFlow`, `RequestServer`; in `Routing\`, the `Router` (built by `RouterBuilder`), its `Route`s and the `RouteContext` each keeps, `UnknownRouteException`; in `Context\`, the user's `Context`, its `KeptRoute`s and its `ContextSerializer`, which signs it with a `Signing\ContextSigner` (`HmacContextSigner`, `UnsignedContext`), and the `UnreadableContextException`, `Signing\ForgedContextException` and `Signing\ExpiredContextException` of a context it can't restore, each a `RefusedContextException` (a `Gateway\RefusedRequestException`); `Signing\SystemClock`, the PSR-20 clock `HmacContextSigner` reads the time from |
| `Controller\` | `AbstractController`, `Request`, `Response` and the response types, `Flow`, the states (`State`, `ControllerState`) |
| `Controller\Parameters\` | what a controller keeps: `Parameters`, `NoParameters`, their `ParametersType` (what `Controller::parametersType()` returns), and the raw `Values` they are read from |
| `Controller\Pagination\` | `PaginatedController`, the `PaginatedList` it shows, the `OtherKeys` handling the keys it doesn't (`StayOnPage`), and its `ShownPage`, `Paginator`, `PageParameters`, `OpeningPage` |
| `Page\` | static and template pages, their display elements, and the page XML parser; inside it, layered too: `Display\` (what is drawn) → `Building\` (what building one needs: the `ElementBuilder` of a display element, the `AttributeValues` it reads, the `Placement` it is told, the `PlacementRule` of where it may be, the `PageXmlException` it throws) → `Template\` (a template's nodes) → `Parser\` (reading the XML files into them) |
| `Message\` | the messages shown on screen: `Message`, `FrameworkMessage`, `Messages` and their XML parser |
| `Xml\` | reading an XML file, its errors with their file and line: `XmlDocument` and its `XmlException` (see [XML files of a service](docs/errors.md#xml-files-of-a-service)) |
| `Minitel\` | the user's terminal: `Terminal`, the `Key` a request comes with (its `FunctionKey`s, or a `ConnectionCode`) and the `KeyHandler` it tells what happened, its settings (`Keyboard`, `LocalEcho`, `Scroll`), its `ScreenSize` and `Color`s, the `InputField` and the `InputForm` (of `FormField`s) where the user types, each a `PageInput` checking its prefill (a field masked by a `Mask`; the cursor and the character of the empty cells, an `InputDisplay`: a dot by default, a space for blank cells; the gateway writes it and a mask as they are, so `RawCharacter` checks each is one character from space to ~), and the `InputValues` typed or prefilled |
| `Vdt\` | Videotex: the content and its codes (`Vdt`, `Videotex`, `G2`), its clear screens (`ClearScreens`), moving it (`Offset`), and writing it again compactly (`Compactor`); in `Playing\`, playing it on a simulated screen (`Parser` and its `Token`s in `Playing\Token\`, `Player`, `Pen`, `ScreenListener`); in `Writing\`, writing it again (`Writer`, `OffsetWriter`); in `Screen\`, the Minitel screen it draws (`Screen`, `Cell`) |
| `Gateway\` | the requests and responses the service handles (`GatewayRequest`, `GatewayResponse`), what responds to them (`Responder`, which `Core\Service` is), and, in `Command\`, the commands a response sends (`Command`: the `WaitForKeyCommand` waiting for a key, the `ReadingCommand`s reading what the user types, `InputCommand` for a field and `FormCommand` for a form, both `PrefilledCommand`s, the `ServiceCallCommand` calling a service, with its `CallMode`) and the `CommandSender` a client sends them with |
| `Client\` | the clients, translating between HTTP and the service's values (`Client`, `ClientExchange`): in `MiniPavi\`, `MiniPaviClient` for the MiniPavi gateway (through `MiniPaviCliGateway`, refusing a body it can't decode with an `UnreadableGatewayRequestException`); in `Html\`, `HtmlClient` for a browser (`/web`, with its page, `HtmlForm`, sealing what it posts back to its context with a `PageSeal`, signed by a `PageSigner`, the `RefusedPageException` of a page it refuses, and the screen drawn in HTML, `HtmlRenderer`) |
| `Http\` | the entry point for the web server, on PSR-7 / PSR-15: `Kernel` (running the request of the globals, or handling one it is given; built by `KernelBuilder`, which also builds the `WiredService` it runs, to run it without HTTP, as `ServiceTester` does; its loggers combined by `CombinedLogger`), `ResponseEmitter` (with its `HeaderSender`), `ServiceRunner` (and `ServiceClient`, a client with the requests it is for, wired once the context's signer is chosen by a `ClientWiring`: `GivenClient`, or `WebClientWiring`, the browsers', signing its pages with a `ContextPageSigner`, giving the `Dispatcher` the case running a `ServiceRunner` through it); in `Dispatch\`, who handles the request (`Dispatcher`, `ConditionalRequestHandler`, `RequestMatcher`s); in `Url\`, the request's URLs (`RequestUrl`, their scheme and host from an `Origin`: `ServiceUrl` or `RequestOrigin`; `UrlAttribute`, `WithUrls`); in `Emulator\`, the emulator browsers are sent to (`EmulatorConfig`, `EmulatorRedirect`) |
| `Testing\` | `ServiceTester`, functional tests of a service, for tests only (needs PHPUnit, in the service's `require-dev`), and the `ErrorRecorder` it records the service's errors with |

## Checks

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

## Coverage and mutation testing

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
the pushes to `main` that change code: any file but the docs (`README.md`, `docs/`,
`CONTRIBUTING.md`), the Claude files (`CLAUDE.md`, `.claude/`), and those neither Infection
nor the tests read (`bin/`, `tools/`, `stubs/`, `mago.toml`, `composer-require-checker.json`,
`.github/dependabot.yml`, `.gitignore`). It runs the tests without `UPDATE_GOLDEN`, so it never writes the golden files.

## Tests

Tests are in `tests/`, with their files in `tests/fixtures/`. Pages are checked through the
screen they draw (`Screen::preview()`). `Offset` is checked in two ways: against the
property that the moved screen is the original one moved, and byte for byte against golden
files (`tests/fixtures/vdt/*.offset_*.vdt`). Run `UPDATE_GOLDEN=1 composer test` to rewrite
the golden files after an intended change.

## Adding a display element or a tag

A new display element of the framework is a `Page\Building\ElementBuilder` (see
[Elements of a service](docs/pages.md#elements-of-a-service)): a case of the `StandardElement` enum, whose
value is its tag, and its builder in `StandardElement::builder()` (whose `tag()` returns that
value), with its rules, if any, in `StandardElement::placementRules()`; then the XML Schema
(`schema/page.xsd`) and the [Page XML format](docs/pages.md#page-xml-format). Its builder's
`attributes()` lists the attributes its `build()` reads: the parser refuses any other, and
`PageXsdTest` checks they are those the schema gives the element, in the same order.
The other tags (`<input>`, `<form>`, `<foreach>`, `<if>`, `<message>`) each have their
`Page\Parser\Tag\TagParser`, by tag in `NodesParser::standard()`, which reads the children
of an element with them, and gives the nodes and the command reading the page's `<input>`
or `<form>` (`ParsedNodes`); each names its attributes where it reads them
(`XmlTag::values('items', 'as', ...)`), refusing the others, as `PageSettings` does for
`<page>`'s; `<message>`'s are read and checked with the page's messages, by
`Message\MessageElement`, which reads those of a messages file too. Both refuse the others
through `Xml\XmlElements::refuseOtherAttributes()`, the one place this rule is.
When the page format changes, change `schema/page.xsd` with the parser:
`tests/Page/Parser/PageXsdTest.php` keeps the two in agreement.

## Continuous integration

GitHub Actions runs the three checks on PHP 8.2, 8.3, 8.4 and 8.5 for every change to the
framework, and the coverage (with its minimum) and the mutation testing (its MSI in the job's
summary, with its minimum, when the change touches code) on PHP 8.4. Each job installs the
newest dependencies its PHP allows: `composer.json` pins the platform to PHP 8.2.0
(`config.platform.php`), so that a local install resolves them for the framework's minimum,
and CI drops that pin before installing (Symfony Console 8 is tested on PHP 8.4 and 8.5, 7.x
on 8.2 and 8.3), and audits them (`composer audit`: a known security advisory, or an
abandoned package, fails). Another job runs the tests on the lowest versions `composer.json`
allows (`composer update --prefer-lowest --prefer-stable`), on PHP 8.2 and 8.5: as the tests
fail on a deprecation, a floor raising deprecations on a newer PHP fails there, and is raised
to the first version without them (nyholm/psr7 1.8.2; psr/http-factory 1.1, through
`conflict`, as only nyholm/psr7 uses it). It also checks, on PHP 8.4, that `composer.json`
is valid (`composer validate --strict`) and declares every PHP extension and library the
code uses ([ComposerRequireChecker](https://github.com/maglnet/ComposerRequireChecker),
configured in `composer-require-checker.json`, which allows PHPUnit's `Assert`:
`Testing\ServiceTester` only suggests PHPUnit, and says so when it is missing). Another job
checks what the package holds (see [Releases](#releases)), and another workflow, on each
PR, that the release notes will list its changes once each, and its breaking changes whole
(see [Releases](#releases)). The workflow's actions are pinned
to a commit, their version in a comment, as a tag can be moved: Dependabot updates them
(`.github/dependabot.yml`).

## Releases

Versions are released with [release-please](https://github.com/googleapis/release-please)
(`.github/workflows/release-please.yml`, configured in `release-please-config.json`). On each
push to `main`, it keeps a release PR open, titled with the next version, whose body holds that
version's notes: the Karma commits since the last release, the `BREAKING CHANGE:` footers
first, then the features, fixes and performance changes (the other types, documentation
included, are left out, unless they break something). Notes too long for a PR body (over
65,536 characters) go to a `release-notes.md` on a side branch, which the body links to.
The PR only changes `.release-please-manifest.json`, the last version released.
release-please reads at most `commit-search-depth` commits back from `main` (2,000 in
`release-please-config.json`, merge commits included; 500 by default), and leaves the older
ones out of the notes, with only a warning in the workflow's log: keep it above the number of
commits since the last release (`git rev-list --count <last tag>..origin/main`).

To release, merge that PR: release-please then tags the version (`vX.Y.Z`) and creates its
[GitHub release](https://github.com/remi-san/minipavi-service/releases) with those notes, and
Packagist sees the tag. There is no `CHANGELOG.md`: the notes are the releases'. In 0.x, a
breaking change bumps the minor version (`0.2.0` to `0.3.0`), a feature or a fix the patch
(`0.2.0` to `0.2.1`). So the notes are right, each commit says what it is (its Karma type),
and each breaking change has its `BREAKING CHANGE:` footer.

release-please reads the commits with its own parser, which loses text or lists a change
twice where git wouldn't:

- **One `BREAKING CHANGE:` footer per commit**, in its own paragraph after the body: a commit
  keeps a single breaking change, so a second footer is left out of the notes. A commit
  breaking two things says both in one footer.
- **No wrapped line of the footer starting with a word and a colon** (`Screen::of()`,
  `InputField::$validWith`, `removed: use...`): the parser takes it for the start of another
  footer, and the note stops at the line before. Wrap the footer elsewhere.
- **No paragraph of the body starting like a Karma subject** (`fix: ...`, `docs(page): ...`):
  it is read as a commit of its own, listed beside the commit's.
- **A PR's title isn't a Karma subject.** PRs are merged with a merge commit, whose message is
  `Merge pull request #<n> from <branch>`, then the PR's title: a title such as
  `fix(vdt): ...` is read as a commit, and the change listed twice. A PR is titled with its
  issue, then what it does: `#389: list every breaking change once in the release notes`.
  Dependabot's PRs keep their title, their commit's `chore(ci): ...` subject, and so does
  release-please's release PR, `chore(main): release <version>`, which release-please writes:
  the notes hide both. The check tells the release PR by its author (`github-actions[bot]`)
  and its branch (`release-please--branches--...`) together, so that no other PR skips it.
- **A PR is merged with a merge commit, never squashed** (squash merging is turned off in
  the repository's settings). A squashed PR would be one commit whose subject is the PR's
  title, which release-please doesn't read, and whose body lists the commits as
  `* feat(...): ...`, which it doesn't read either: none of the PR's changes would be in
  the notes, and no check would tell.
- **No `BEGIN_COMMIT_OVERRIDE` in a PR's body, not even quoted**: release-please would read
  what follows it (up to `END_COMMIT_OVERRIDE`, or the end of the body) instead of each of
  the PR's commits, and of its merge commit, and list its entries once for each. A commit
  to correct is reworded on the branch.

The Release notes workflow (`.github/workflows/release-notes.yml`) checks a PR for these: it
parses its commits, and its merge commit, with release-please itself, at the version the
release workflow runs, and fails on a footer the notes wouldn't keep whole, a change they
would list twice, a title read as a commit (except a Dependabot PR's or the release PR's), or
a commit override in the PR's body. It runs again when the PR's title or body is edited.
A commit it refuses is reworded on the PR's branch (`git rebase -i`, then
`git push --force-with-lease`). To run it locally (Node.js), install release-please as the
workflow does, then:

```sh
node .github/release-notes/check.cjs <release-please-action>/node_modules/release-please origin/main..HEAD
```

The notes of a release too large for the PR's body lose their non-ASCII characters
(`### � BREAKING CHANGES`, `…` and `€` replaced): release-please writes the
`release-notes.md` it links to with them mangled (v0.2.0's). Release before the notes get
that long (65,536 characters), or correct the GitHub release's notes once it is created.

What a service installs from Packagist is the tag's `git archive`, without the files only
used to work on the framework (the tests, the Claude files, the checks' tools and
configurations...), which `.gitattributes` leaves out (`export-ignore`). The package keeps
what a service needs at run time, its `README.md`, `docs/` (the docs of the version
installed) and `LICENSE`. CI's Package contents job lists the entries the archive may hold at
its root, and fails on any other, or a missing one: a new file at the root is either added to
that list, when a service needs it, or left out in `.gitattributes`
(`git archive HEAD | tar -t` lists the package).

The workflow runs with the `GITHUB_TOKEN`, so the release PR and the tag start no workflow:
CI doesn't run on the release PR, which changes no code. It needs "Allow GitHub Actions to
create and approve pull requests" (the repository's Settings, Actions, General).
