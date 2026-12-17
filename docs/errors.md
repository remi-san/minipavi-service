# Errors and XML files

The errors the framework throws, and how a service reads XML files of its own, with the same
errors giving the file and line.

## Errors

Every error of the framework implements **`MiniPaviService\MiniPaviServiceException`** (a
`\Throwable`): a service catches them in one place, or each by its type, which keeps its SPL
parent.

| Exception | Is a | For |
|---|---|---|
| `InvalidValueException` | `\InvalidArgumentException` | a value the framework can't take: a `Position` off the screen, a `Paginator` with a negative item count or no item per page, an empty `HmacContextSigner` key or a context lifetime under a second or over a year (`HmacContextSigner::MAX_LIFETIME`), a `SERVICE_URL` that `ServiceUrl` can't read or `TRUSTED_PROXIES` that `RequestOrigin` can't read, a font file that `KernelBuilder::withFont()` or `HtmlFont` can't read, a client name that `KernelBuilder::withoutClient()` doesn't find (misspelt, or already taken out), Videotex drawing more cells than a `DrawingLimit` allows, raw Videotex (`new Vdt()`) with a byte from 0x80, which the gateway would send as `?`, parameters the context can't write (text that isn't UTF-8), a context longer than the 64,000 characters the gateway gives back (`GatewayResponse`)... |
| `Page\Building\PageXmlException` | `\RuntimeException` | a page file missing, or invalid, with its file and line (see [Page XML format](pages.md#page-xml-format)) |
| `Page\Template\TemplateException` | `\RuntimeException` | a template that can't be displayed with its data, with its file and line |
| `Xml\XmlException` | `\RuntimeException` | an XML file read with `XmlDocument` that isn't well-formed, or whose root is another element, with its file and line (see [XML files of a service](#xml-files-of-a-service)); the framework's parsers throw theirs instead |
| `Message\MessagesException` | `\RuntimeException` | a messages file that can't be read, messages without text, or a message that can't be shown with its variables, naming it (see [Messages](messages.md)) |
| `Core\Routing\UnknownRouteException` | `\Exception` | a route the router doesn't have: a context at a route removed, or a controller going to it |
| `Core\Context\UnreadableContextException` | `\RuntimeException` | a context that isn't a JSON object |
| `Core\Context\Signing\ForgedContextException` | `\RuntimeException` | a context the signer didn't sign |
| `Core\Context\Signing\ExpiredContextException` | `\RuntimeException` | a context the signer signed, past its lifetime |
| `Core\Context\RefusedContextException` | an interface | the three of a context that isn't restored: `UnreadableContextException`, `ForgedContextException`, `ExpiredContextException` (the last two also for an input, or lines kept, that the web client's page posts back unsigned or expired: `ContextPageSigner`) |
| `Client\Html\RefusedPageException` | `\RuntimeException` | a page the browser posts back that the web client refuses: a hidden value over 32 KB (`HtmlForm::MAX_POSTED_BYTES`), a context over 256,000 bytes (`HtmlForm::MAX_POSTED_CONTEXT_BYTES`), a screen drawing more than 32,768 cells (`HtmlForm::MAX_POSTED_CELLS`) or with a byte from 0x80 (`new Vdt()`), more lines than an input has, a key its input isn't validated with, or an input or lines kept sealed to another context (`PageSeal`) |
| `Client\MiniPavi\UnreadableGatewayRequestException` | `\RuntimeException` | a request posted as the gateway's (`MiniPaviCliGateway::read()`) whose body `MiniPaviCli` can't decode: not JSON, or nested deeper than 10 levels; its previous exception is the `\JsonException` saying why |
| `Gateway\RefusedRequestException` | an interface | a request refused, as anyone can send one: a `RefusedContextException`, a `RefusedPageException` or an `UnreadableGatewayRequestException` (logged as a warning, `Request refused`, and responded to with the error response) |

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
[`Service`](service.md#service)); the errors of the [command line](cli.md) are shown by Symfony
Console.

## XML files of a service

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
