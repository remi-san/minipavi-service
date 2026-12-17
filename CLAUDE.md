# CLAUDE.md

## What this project is

**`remi-san/minipavi-service`**: a PHP 8.2 library (namespace `MiniPaviService`) for writing
Minitel services behind a MiniPavi gateway. It provides XML pages and templates, controllers,
routing, the user context, and Videotex (`.vdt`) handling. Its docs are for developers
writing a service: a short `README.md` (what it is, installing, starting a service), and one
page per topic in `docs/` (`docs/README.md` is the index; the API, the page XML format in
`docs/pages.md`...). What only matters to people working on the framework (layers and
namespaces, checks, coverage and mutation testing, golden files, CI) is in `CONTRIBUTING.md`.
Keep the page of `docs/` on the topic up to date when behaviour or the XML format changes,
`CONTRIBUTING.md` when the framework's internals or checks change, the XML Schemas
(`schema/page.xsd`, `schema/messages.xsd`) when the XML formats change, and `SECURITY.md`
(how to report a vulnerability, and what is or isn't one) when what the framework protects
changes (context signing, page input sealing, bounds on posted input, HTML escaping in the
web client's page). `bin/minipavi` is its command line (`lint`, `preview`, `vdt-offset`), `vendor/bin/minipavi`
in a service.

It is on [Packagist](https://packagist.org/packages/remi-san/minipavi-service), and versioned
(tags such as `v0.1.0`), released with release-please: merging its release PR tags the next
version and publishes its notes as a GitHub release, built from the commit messages (see
"Releases" in `CONTRIBUTING.md`). The user merges that PR; the agents never touch it.

## Its users

Services hold a fixed version of the framework, and move to a new one when they choose to.
Changing the framework doesn't need checking or updating them: change its API freely, without
deprecation shims. Do mark each breaking change (`BREAKING CHANGE:` in the commit footer, and
in the PR), so that it shows when a service updates.

## Workflow for fixing an issue

The developer agent follows these steps (see [Working with agents](#working-with-agents)).
Work is tracked in GitHub issues on this repository. The framework's open issues were moved
here from remi-san/minipavi-stack; its closed ones (prefixed `framework:`) stay there, and the
moved ones link to them as `remi-san/minipavi-stack#<n>`. For each issue:

1. **Read the issue** (`gh issue view <n>`) and the code it points to. If the proposal no longer matches the code, or the issue is ambiguous, say so
   before starting.
2. **Create a branch from an up-to-date `main`**. Never commit to `main` directly.
   ```sh
   git switch main && git pull --ff-only
   git switch -c <type>/<issue-number>-<short-slug>   # e.g. fix/1-change-page-state
   ```
   Fix one issue per branch, and open its PR against `main`: don't stack a PR on another
   PR's branch (branches aren't deleted on merge, so GitHub doesn't retarget it, and it would
   be merged into a dead branch).
3. **Make small commits** that follow the Karma convention (below). Each commit does one
   thing and leaves the code working. A refactoring, a behaviour change, and the docs update are
   separate commits.
4. **Verify** before pushing (see [Checking a change](#checking-a-change)).
5. **Push and open a PR** against `main`:
   ```sh
   git push -u origin HEAD
   gh pr create --base main --title "#<n>: <subject>" --body "..."
   ```
   The PR's title is the issue, then a Karma-style subject without its type and scope
   (`#389: list every breaking change once in the release notes`), never a Karma subject: the
   PR is merged with a merge commit (never squashed, which would hide its commits from the
   release notes), whose message holds the title, and release-please would read a Karma title
   as a second commit (see "Releases" in `CONTRIBUTING.md`). The PR body states what changed
   and why, how it was checked, and any follow-up. It ends with `Closes #<n>`. Don't merge the
   PR: the user reviews and merges it.

## Working with agents

The issues are worked on by three agents, defined in `.claude/agents/`, each in its own git
worktree: a **developer**, who resolves the issue and opens its PR, a **reviewer**, who
reviews that PR, and a **tester**, who checks in the MiniPavi emulator what a Minitel shows
with it. The developer and the reviewer are strong in architecture, OOP and testing; all three
follow this file. The main session doesn't write the code: it starts the agents, carries
messages between them, and keeps the user informed. It does write the Claude files
(`CLAUDE.md`, `.claude/`) itself.

1. **Start on the user's word.** When the user says to start an issue, start a new
   developer: the `Agent` tool with `subagent_type: "developer"`
   and `isolation: "worktree"`, giving it the issue number and any decision the user has
   already made. One issue at a time. Say then whether the issue changes what a Minitel
   shows (the bytes written, a page's layout, the Videotex engine), and so needs the tester.
2. **Questions go to the user.** When the developer reports a question or an ambiguity, ask
   the user (with the developer's options and recommendation), and send the answer back with
   `SendMessage`, to the same developer.
3. **Review once the PR is pushed.** When the developer reports its PR, check the Claude files
   (`CLAUDE.md`, `.claude/`) against it: when it makes them obsolete (a workflow, versioning or
   convention they describe), commit their update on the PR's branch yourself, and tell the
   developer to pull it before its next push. That update is part of the PR, not a follow-up,
   so it's done before the review, and the reviewer checks it with the rest. Then start a new
   reviewer (`subagent_type: "reviewer"`, `isolation: "worktree"`) with the PR and issue
   numbers. When
   the issue changes what a Minitel shows, start a new tester too (`subagent_type: "tester"`,
   `isolation: "worktree"`), with the PR and issue numbers and any case to check. Its report
   goes to the reviewer with the developer's answer, from the next round on.
4. **Relay every round.** Give the user each review's verdict and findings (numbered,
   blocking or not, and the developer's answer to each from round 2 on), and the tester's
   verdict and cases (what the emulator showed on `main` and on the branch), then carry on
   without waiting, unless the user steps in.
5. **Loop until approved.** On `CHANGES REQUESTED`, or a case the tester says doesn't show
   as expected (a blocking finding), send the findings, unedited, to the same developer
   (`SendMessage`). When it has pushed, send its answer to the same reviewer, and to the same
   tester when the screen may have changed, for the next round. Keep the agents for the whole
   issue, so they keep their context.
6. **Three rounds at most.** A round is one review (and the tester's check with it). If the
   reviewer hasn't approved, or the tester still sees a blocking case, after the third, stop
   and ask the user what to do: list each open finding with both sides' arguments, and your
   own view.
7. **Approved: hand over.** Once the reviewer approves and the tester (if any) sees what the
   issue expects, add the `reviewer approved` label to the PR
   (`gh pr edit <n> --add-label "reviewer approved"`), and tell the user the PR is ready, with
   its link and a summary of the rounds. If the developer pushes to it afterwards, remove the
   label until the reviewer approves again. The user reviews and merges it; the agents never
   merge.

## Commit messages: Karma convention

```
<type>(<scope>): <subject>

<body>

<footer>
```

- **type**:
  - `feat`: new feature
  - `fix`: bug fix
  - `docs`: documentation only
  - `style`: formatting, no code change
  - `refactor`: neither a fix nor a feature
  - `perf`: performance
  - `test`: tests
  - `chore`: build, tooling, dependencies
- **scope**: the part touched, e.g. `vdt`, `page`, `router`, `context`, `controller`, `client`,
  `http`, `cli`.
- **subject**: imperative, present tense, lowercase, no final period, about 70 characters at
  most. For example, `fix(context): fall back to the default route when it is missing`.
- **body** (optional): why the change was made and how it differs from before, wrapped at 72
  columns.
- **footer**: `Refs #<n>` on intermediate commits, and `Closes #<n>` on the commit that
  resolves the issue (if the PR body doesn't already say it). Put `BREAKING CHANGE: ...` there
  when a public API changes: one per commit (a commit with two breaking changes is split, or
  they are told in one footer), in its own paragraph, and with no wrapped line of it starting
  with a word and a colon (`Screen::of()`, `InputField::$validWith`), which would cut it.
- No paragraph of the body starts like a Karma subject (`fix: ...`): it would be read as a
  commit of its own.

The release notes are built from these messages: every `BREAKING CHANGE:` footer (whatever
the type) comes first, whole as long as the rules above are kept, then the subjects of the `feat`, `fix` and `perf` commits; the other
types are left out. So pick the type for what the change is to a service, and write the
subjects and footers that show for a developer writing a service: what changed for them, and
what they must do.

## Checking a change

- **Syntax**: `php -l` on every changed file
  (`git diff --name-only main -- '*.php' | xargs -n1 php -l`).
- **Formatting**: `composer cs` (Mago's formatter).
- **Tests and static analysis**: `composer test` (PHPUnit, `tests/`) and `composer analyse`
  (Mago's linter, analyzer and guard, `mago.toml`, failing on any issue; the guard checks
  each namespace's dependencies, so a new use of a layer or library may need its rule). Add
  or update tests for the changed behaviour. A fix starts with a test that fails without it.
  CI runs `cs`, `analyse` and `test` on PHP 8.2–8.5 (`.github/workflows/ci.yml`), each
  with the newest dependencies its PHP allows, and `test` with the lowest ones too (on 8.2
  and 8.5, failing on any deprecation); it also validates `composer.json` and runs
  `composer audit`. So a new or changed requirement needs a floor that passes the tests
  cleanly. Its `Package contents` job checks the root entries of `git archive HEAD`
  against the files a service needs: a new file or folder at the root is either
  `export-ignore`d in `.gitattributes` (development files) or added to that job's list
  (runtime files). The `Release notes` workflow (`.github/workflows/release-notes.yml`)
  parses the PR's commits and its title with release-please, and fails on a footer the notes
  wouldn't keep whole, a change they would list twice, a title read as a commit (except
  Dependabot's and release-please's release PR's), or a PR body holding release-please's
  commit-override marker, even quoted; it runs again when the title or the body is edited. A
  commit it refuses is reworded on the branch. The PR must be green.
- **Coverage and mutants**: `composer coverage` fails below 99% of lines (in `composer.json`),
  and `composer mutation` (Infection) below 95% of MSI and covered MSI (in `infection.json5`).
  Both minimums are fixed: a PR doesn't change them, neither raising them when tests are
  added nor lowering them to let a change through. Infection lists the escaped mutants in
  `build/infection/infection.log`: a changed behaviour's mutants should not escape. CI runs both on PHP 8.4, the mutation testing only
  when the change touches code (its `changes` job lists the paths in
  `.github/workflows/ci.yml`), so a PR changing only docs or Claude files has no Mutation
  testing result (the job's log lists the escaped mutants). Only CI runs Infection on the
  whole project: locally, the developer and the reviewer run it on the `src/` files the PR
  concerns, with the tests that cover them: the files it changes, or, for a PR that only
  changes tests, the files those tests are about: `vendor/bin/infection --filter=src/A.php,src/B.php
  --only-covering-test-cases --min-msi=0 --min-covered-msi=0` (`--only-covering-test-cases`
  runs, for each mutant, only the tests covering its line, whichever file they are in; don't
  add `--map-source-class-to-test`, which keeps only `<Class>Test` and misses, e.g.,
  `ElementLayoutTest` for the page builders; the minimums apply to the whole project, so they
  are off here). Both need pcov or Xdebug.
- **Videotex output**: `tests/Vdt` compares `offset()` with golden files. After an intended
  change to the bytes written, regenerate them with `UPDATE_GOLDEN=1 composer test`, and
  explain the change in the commit.
- **What a user sees**: for a change to what is shown on a Minitel, try it in a service on a
  local MiniPavi stack (the skeleton's README says how), pointing the service at a local clone
  with a `path` repository (see "Installing" in the README), without committing that.

Say in the PR which of these checks were run, and which weren't.

## Code conventions

- PHP 8.2+, PSR-4 under `src/`. Prefer `final` and `readonly` classes, enums over string
  constants, and typed parameters and returns.
- **Public properties or methods.** A readonly class that only carries data (built from
  values, with no collaborator, its methods only deriving from them: `Position`,
  `InputField`, `Request`, `GatewayRequest`, the commands) shows each value it is built from
  as a public readonly property, and what it derives as a method; it doesn't add a method
  that only returns a property. A class with collaborators or mutable state (a controller,
  `ShownPage`, `Cursor`, `Context`) keeps its properties private, and shows what it offers
  through methods, as an interface does. A value a class only reads to derive others stays
  private (`Terminal`'s socket type, behind `isAdapter()`), as does a hidden representation:
  that of a class built only through its named constructors and withers (`Attributes`,
  `Zone`, read through methods: `is*()`, `background()`...), or of a value read only as a whole (`Vdt`, through
  `toString()`). Two exceptions to "no method that only returns a property": a boolean flag
  may be shown as `is*()` (`Part::isRight()`), and a method an interface declares stays a
  method (`StaticContent::display()`, `ClientExchange::request()`).
- The style is Mago's formatter (PER Coding Style), with `declare(strict_types=1)`. Run
  `composer install` once, then `composer cs` before committing (`composer cs-fix` formats).
  Don't mix reformatting into a fix.
- Don't turn off or ignore a Mago rule to make an issue go away: fix the code. When a rule
  conflicts with a convention, or Mago's analyzer can't follow correct code, say why in
  `mago.toml`, ignoring it only in the files concerned. There is no lint baseline: turning a
  rule on means fixing its issues, unless the user asks for a baseline
  (`vendor/bin/mago lint --generate-baseline`, set in `mago.toml`, with
  `mago lint --fail-on-out-of-sync-baseline` back in `composer analyse` so that stale entries
  fail).
- The size and complexity metrics (`too-many-methods`, `cyclomatic-complexity`...) run at
  Mago's default thresholds, and are enforced if and only if that doesn't hurt the design. A
  class over a threshold is fixed when the fix makes it better: a class with more than one
  concern is split. A class whose size comes from one cohesive, deliberate API (a fluent
  builder, a DSL, a value object with a read or a wither per value), which a split would make
  worse, is excluded from that rule in `mago.toml` instead, with its reason next to it
  (`too-many-methods` lists them). Don't split a class only to get under the count, nor game
  it (merging methods behind a flag, moving them out only for the metric): warn the user,
  with what the fix would look like and cost, and let them decide on the exclusion.
- Document classes and methods with PHPDoc (`/** ... */`, typed `@param` / `@return`).
- Errors in page XML must give the file and line (`PageXmlException`), as they do now.
