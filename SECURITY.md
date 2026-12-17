# Security policy

## Supported versions

Only the [latest release](https://github.com/remi-san/minipavi-service/releases/latest) gets
security fixes. In 0.x, a fix comes as a new version, a patch or the next minor one (see
"Installing" in the [README](README.md#installing)): there are no fixes to older versions.

## Reporting a vulnerability

Report it privately, through GitHub's private vulnerability reporting:
[Report a vulnerability](https://github.com/remi-san/minipavi-service/security/advisories/new).
Don't open a public issue or pull request for it.

Say which version, what an attacker can do, and how (a request, a page, a context...), ideally
with a way to reproduce it.

## What to report

What lets anyone get past what the framework says it guarantees, for example:

- a context the service didn't sign, or past its lifetime, being accepted, or a signed one
  being changed ([The context and its secret](docs/service.md#the-context-and-its-secret));
- an input, or lines kept, that the web client's page posts back being accepted though
  changed, unsigned, or sealed to another context
  ([`HtmlClient`](docs/service.md#htmlclient));
- what the web client's page posts back getting past its bounds (its size, the cells a
  screen draws, the keys and lines of an input), or making the service use far more time or
  memory than those bounds allow ([`HtmlClient`](docs/service.md#htmlclient));
- the web client's page showing what a user or a request sent as HTML or script
  (cross-site scripting).

## What isn't a vulnerability of the framework

What its documentation already says it doesn't do, among them:

- a signed context sent back within its lifetime, from any session, or read: signing stops it
  from being changed, not replayed nor read
  ([What signing doesn't do](docs/service.md#the-context-and-its-secret));
- the request's `Terminal` (its address, its kind of connection) being what the request
  claims: MiniPavi doesn't authenticate the gateway to the services
  ([Nor is the terminal checked](docs/service.md#the-context-and-its-secret));
- the request's `$content` being what anyone posts: a service validates it
  ([Requests](docs/controllers.md#requests));
- a service run with an unsigned context (`withUnsignedContext()`), with a key under 32
  bytes (logged with a warning), or sharing its key with another service.

A vulnerability of a service built with the framework, of MiniPavi, or of a library it uses
(`ludosevilla/minipavi-cli`, Symfony...) is reported to them.

## After a report

The framework has one maintainer, who works on it in their own time: there is no set
response time. The report is acknowledged, then confirmed or not, in the advisory, where the
fix is discussed. A confirmed vulnerability is fixed in a new release, and the advisory
published with it, crediting the reporter if they wish.
