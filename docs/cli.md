# Command line

`bin/minipavi` is the framework's command line, built with `symfony/console`: Composer installs
it in a service as `vendor/bin/minipavi` (`minipavi list` lists its commands, `minipavi help
<command>` describes one). The commands reading pages read them as the service does, given:

- `--messages <messages.xml>`: the service's messages, over the framework's (a page's
  `<message>` must be one of them); without it, the framework's only;
- `--elements <elements.php>`: a PHP file returning all the display elements of the pages,
  the `PageElements` the service gives `PageXmlParser` (see
  [Elements of a service](pages.md#elements-of-a-service)), the framework's included if it keeps them;
  without it, the framework's (`StandardElements`). The file is run with the service's
  autoloader. The command fails if it can't be read, doesn't return a `PageElements`, or
  gives two elements of one tag.

```sh
vendor/bin/minipavi lint --messages config/messages.xml \
  --elements config/elements.php config                                # every page, for CI
vendor/bin/minipavi preview config/pages/games.xml games.json          # the screen of a page
vendor/bin/minipavi vdt-offset --preview -- images/background.vdt 8 -2 # move a Videotex page
```

- **`lint [--messages <messages.xml>] [--elements <elements.php>] <path>...`** parses every
  page (XML file whose root is `<page>`) of the files and folders given, with their
  subfolders, as the service does: other XML files are skipped. Each error is printed with its
  file and line, and the command exits with 1 on an error, or if it found no page.
  [The skeleton](https://github.com/remi-san/minipavi-service-skeleton) runs it with
  `composer lint`, in CI.
- **`preview [--messages <messages.xml>] [--elements <elements.php>] <page.xml> [<data.json>]`**
  prints the screen a page draws, as text (`Screen::preview()`): a template with the variables
  of a JSON object (e.g. `{"games": [{"name": "Rocket Rescue"}]}`).
- **`vdt-offset [--preview] <input.vdt> <x> <y> [<output.vdt>]`** moves the content of a
  Videotex page by `x` columns and `y` rows (negative: left, up), with `Offset` (see
  [Videotex content](videotex.md)), a whole screen at most (`x` from -40 to 40, `y`
  from -24 to 24, or it fails; a page that scrolls in roll mode can't be moved, and fails
  too, as does one with a byte from 0x80, which the gateway would send as `?`): to the output file, or the standard output; input `-`
  reads the standard input. `--preview` prints the screen as text, before and after: with an
  output file, the file is written too; without one, only the preview is printed, not the
  moved page. A negative number would be read as an option: put `--` before the arguments
  (`vdt-offset -- background.vdt 8 -2`).

Exit codes: 0 on success, 1 when the command fails (an error in a page, a file it can't read
or write, a wrong command line). The commands are Symfony `Command`s, in `Cli\`.
