# Videotex content

Videotex goes through the framework as a **`Vdt` value**, never as a string: pages display
one (`Page::display()`), responses and `Flow::respond()` take one, and `GatewayResponse` holds
one. Only the gateway (`MiniPaviCliGateway::send()`) turns it into bytes. Text and
Videotex can't be mixed up:

```php
Vdt::text('Déjà vu');                       // text: its accents encoded in G2
Vdt::textLength('Suite…');                  // 8: the characters it shows ("Suite...")
new Vdt("\x0C");                            // raw Videotex, 7-bit bytes only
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

A `Vdt` keeps its bytes, and reads them only to play, show or move them (below). Raw Videotex
(`new Vdt()`) has 7-bit bytes only, as `Vdt::text()` sends: a byte from 0x80 is an
`InvalidValueException`, naming the first one and its offset (from 0, as a hex editor shows
it). `MiniPaviCli::send()` turns what it sends into 7 bits, and would send that byte as `?`,
which the Minitel shows: the screen model (`Screen`) would draw something else. A `.vdt` file
saved with its parity bit, or text in another encoding, is refused so (`<image>` and
`<background>` refuse it, naming the file), rather than shown as `?`.

Codes to send as they are have names: `Vdt\Videotex` for Videotex's control codes and
sequences (`CLEAR_LINE`, `CURSOR_OFF`, `RESET_CHARSETS`...; an attribute, colours and sizes
included, is written with its class of `Vdt\Screen\Attribute`, above), and the `Minitel\Keyboard`,
`Minitel\LocalEcho` and `Minitel\Scroll` enums for the sequences configuring the Minitel
(`Keyboard::Lowercase->sequence()`...). A page sends them itself, from the attributes of
`<page>` (see [Page XML format](pages.md#page-xml-format)); `Page\Setup::around()` sends them around other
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
without `repeatChar()`'s REP of 0; a count below 1 is an `InvalidValueException`, as is a
character from 0x80, raw Videotex as `new Vdt()` takes it), and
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
  positioning resets. Row 0, the status line, is not moved. Content that scrolls in roll mode (the
  cursor going past row 24, or up from row 1) is refused with an `InvalidValueException`,
  even when not moved: a Minitel scrolls the whole screen, not the part the content is moved
  to, so a scroll can't be moved with it. Content in roll mode that doesn't scroll is moved. A double-height or double-size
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
  screen, not by what drew it. Written again, it stays as it is (`compact()` of its result
  is that result), so a screen posted back unchanged keeps its size. In roll mode, what scrolled is written where the screen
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

`bin/minipavi vdt-offset` does the same from the command line (see [Command line](cli.md)).
