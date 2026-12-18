# Messages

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
text or attribute of a page, see [Page XML format](pages.md#page-xml-format)):
in a messages file or a page's `<message>`, an error of the file with its line
(`MessagesException`, `PageXmlException`), which `minipavi lint` reports; in texts given in
code (`new Messages([...])`, `with([...])`), a `MessagesException` naming the message, when
they are built. A message without text, or a placeholder without its variable or whose value
isn't text (an array, an object without `__toString()`), is a `MessagesException` naming the
message, when it is shown; a messages file that can't be read is a `MessagesException` with
the file and line. A `<message>` takes only its `name`, in a messages file as in a page:
another attribute (`<message name="welcome" lang="fr">`, or a misspelt `nom`) is refused, with
the file and line (`MessagesException`, `PageXmlException`), naming the one it takes. An
attribute in a namespace (e.g. `xsi:noNamespaceSchemaLocation`) isn't the format's: it is left
alone. `schema/messages.xsd` describes messages files, and refuses those attributes too.

## Reading files

`PageXmlParser` (pages and their `.vdt` files, through `PageFiles`), `MessagesXmlParser`
(messages files, the framework's included) and `HtmlFont` (the font of the HTML client)
read files through an `Io\FileReader`: `read($file)` gives the content, or `null` if it can't
be read (missing, unreadable, a folder, or a path with a NUL byte). By default it is
`Io\Files`, which reads them from disk. Give another as their last argument to read them from
elsewhere, e.g. from memory in a test:

```php
// $files implements FileReader
$messages = (new MessagesXmlParser($files))->parseFile('messages.xml', (new MessagesXmlParser())->defaults());
$parser = new PageXmlParser($messages, files: $files);
```

`MessagesXmlParser::defaults()` reads the framework's messages (`config/messages.xml`, in the
framework's folder) through its reader too. With a reader that doesn't have them (e.g. one
from memory), read them with a `MessagesXmlParser` built without a reader, as above, or have
the reader fall back to `Io\Files`.

The commands of the [command line](cli.md) take theirs too: `Cli\PreviewCommand` reads
the files it is given (the page and its `.vdt` files, the data, `--messages`) through a
`FileReader`; `Cli\LintCommand` finds the files of the paths it is given through an
`Io\FileFinder` (`find($path, $extension)`: the file at the path, or the files with the
extension of the folder and its subfolders, sorted; `null` if there is nothing at the path)
and reads them (the pages and their `.vdt` files, `--messages`) through a `FileReader`; and
`Cli\VdtOffsetCommand` reads its input through a `FileReader` and writes its output through an
`Io\FileWriter` (`write($file, $content)`, `false` if it can't), all `Io\Files` by default.
