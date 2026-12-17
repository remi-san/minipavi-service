# Pages

What a Minitel shows is described in page XML files, read by `PageXmlParser` into a `Page`
that a [controller](controllers.md) displays. Their texts can come from
[messages](messages.md), and their pictures from [Videotex](videotex.md) files.

## Displaying a page

Pages are displayed for the user's terminal, which `<endkey>` depends on:
`$page->display($request->terminal, $data)`; display elements get it too
(`Element::toVdt(Terminal $terminal): Vdt`).

## Page XML format

A page file has a `<page>` root, read by `PageXmlParser`. Errors throw a `PageXmlException`
giving the file and line. They are found when the page is parsed (`minipavi lint` parses every
page, see [Command line](cli.md)): the elements of a static page, and those of a
template without placeholders, are built then (a missing `.vdt` file, an unknown color...).
An element takes the attributes listed below, and `<page>` those of its settings: any other (a
typo, such as `colr`, or another element's, such as `fill` on a `<line>`) is refused, as an
unknown element is, naming those the element takes. An attribute in a namespace (e.g.
`xsi:noNamespaceSchemaLocation`, see [XML Schema](#xml-schema)) isn't the format's: it is
left alone.
Only a template's elements with placeholders are built when displayed, and their errors throw
a `TemplateException`, with the file and line too; in a `<foreach>`, so is an element's `row`. The screen is 40 columns × 24 rows (row 0 is the status line), and
elements are drawn in order:

| Element | Draws |
|---|---|
| `<background>file.vdt</background>` | Videotex page from the page's folder or one of its subfolders (e.g. `images/logo.vdt`; `/` or `\` between folders, but not first, nor `..` or a Windows drive such as `C:`), sent as is (e.g. made with a Videotex editor). A file with a byte from 0x80, which the gateway would send as `?`, is refused (see [Videotex content](videotex.md)). Put it first to draw over it. |
| `<image row col>file.vdt</image>` | Videotex picture from the page's folder or one of its subfolders, drawn with its top-left cell (row 1, column 1 of the file) at `row`, `col` (default 1, 1): what goes past the screen is cut, and it doesn't clear the screen. A picture that scrolls in roll mode is refused: the Minitel would scroll the whole screen; so is one with a byte from 0x80, which the gateway would send as `?` (see [Videotex content](videotex.md)). In a template, the file name can be a placeholder (`{{game.image}}`), and in a `<foreach>`, `row` is relative to the item, to show a picture per item |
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
of the service for this page (see [Messages](messages.md)).

`<page type="static">` is drawn as is. `<page type="template">` can also have placeholders and
instructions, filled in with the data given to `Page::display($terminal, $data)`:

| Syntax | Meaning |
|---|---|
| `{{name}}`, `{{service.code}}` | placeholder, in any text or attribute (not in `<input>`); dotted paths go through arrays and public object properties (or those an object gives through `__isset()` and `__get()`): any other is an unknown variable. A `{{...}}` that isn't a placeholder (`{{1}}`, `{{user-name}}`, `{{user.}}`), which would be shown as it is, is refused in any page, static or template, in any text or attribute, when the page is read |
| `<foreach items="services" as="service" row="5" step="2">…</foreach>` | repeats its content for each item of the variable `items` (a name or a dotted path, as an `<if>`'s `test`, not a `{{placeholder}}`), `step` rows apart (default 1), from `row` (default 1, 0 inside another `<foreach>`). Inside, rows are relative to the item (0 = its first row), and `loop.index` (from 1), `loop.count`, `loop.first` and `loop.last` are available. The items are an array or any iterable: a generator, or another `Traversable`, is read once when the page is displayed, so that every `<if>` and `<foreach>` naming it sees the same items |
| `<if test="loop.last">…</if>` | content shown only if the variable is set and not empty (as PHP tests it; a collection, or an iterable such as a generator, when it has items) |
| `<if test="!loop.last">…</if>` | … or only if it is not |

## Elements of a service

`PageXmlParser` takes, after the messages, all the display elements of the pages: a
`Page\Parser\PageElements`, the framework's (`StandardElements`) by default. A service adds its
own by giving its `PageElements` with the framework's, in an `ElementSets`. For each page,
`builders()` gets the files of the page's folder (`PageFiles`, whose `read()` reads each file
as a `Vdt`, once for the page, though a template builds its elements at each display) and the page's
messages, and returns a `Page\Building\ElementBuilder` per element: its tag, the names of its
attributes (`attributes()`, all those `build()` reads: the parser refuses any other when the
page is read, as for the framework's elements, but those in a namespace), and how it is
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

    public function attributes(): array
    {
        return ['row', 'col', 'value'];   // row and col: position()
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
(`--elements`, see [Command line](cli.md)). The service's container can require that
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

## XML Schema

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
placeholder in a static page, or a second `<input>` or `<form>`). Both refuse unknown elements
and attributes; the schema also refuses attributes in a namespace other than `xsi:`, which the
parser leaves alone.
