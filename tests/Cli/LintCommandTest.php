<?php

declare(strict_types=1);

namespace MiniPaviService\Tests\Cli;

use MiniPaviService\Cli\ElementsOption;
use MiniPaviService\Cli\Input;
use MiniPaviService\Cli\LintCommand;
use MiniPaviService\Cli\MessagesOption;
use MiniPaviService\Cli\PageParserOptions;
use MiniPaviService\Cli\XmlRoot;
use MiniPaviService\Message\MessagesXmlParser;
use MiniPaviService\Page\Building\PageXmlException;
use MiniPaviService\Page\Parser\PageXmlParser;
use MiniPaviService\Tests\Support\Page\MemoryFiles;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Exception\RuntimeException;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * With the files in memory: how the files of a folder are found on disk is FilesTest's
 */
#[CoversClass(ElementsOption::class)]
#[CoversClass(Input::class)]
#[CoversClass(LintCommand::class)]
#[CoversClass(XmlRoot::class)]
#[CoversClass(MessagesOption::class)]
#[CoversClass(PageParserOptions::class)]
final class LintCommandTest extends TestCase
{
    /** The files returning elements: PHP files, required from the disk */
    private const ELEMENTS = __DIR__ . '/../fixtures/elements';

    private CommandTester $tester;

    /** The files of the last lint(), which record the paths read */
    private MemoryFiles $files;

    public function testChecksThePagesOfAFolderAndItsSubfolders(): void
    {
        self::assertSame(Command::SUCCESS, $this->lint(
            [
                'pages/home.xml' => '<page type="static"><text>Home</text></page>',
                'pages/sub/list.xml' => '<page type="template"><text>{{title}}</text></page>',
                'pages/sub/MENU.XML' => '<page type="static"><text>Menu</text></page>',
                // Not pages: skipped
                'pages/messages.xml' => '<messages><message name="x">X</message></messages>',
                'pages/notes.txt' => 'not XML',
            ],
            ['pages'],
        ));
        self::assertSame("3 pages checked, 0 errors\n", $this->tester->getDisplay());
        self::assertSame('', $this->tester->getErrorOutput());
    }

    public function testReadsEachFileOnce(): void
    {
        self::assertSame(Command::SUCCESS, $this->lint([
            'pages/home.xml' => '<page type="static"><text>Home</text></page>',
            'pages/messages.xml' => '<messages><message name="x">X</message></messages>',
        ], ['pages']));
        self::assertSame(['pages/home.xml', 'pages/messages.xml'], $this->files->read);
    }

    public function testChecksAFileGivenWhateverItsExtension(): void
    {
        self::assertSame(Command::SUCCESS, $this->lint([
            'pages/home.page' => '<page type="static"><text>Home</text></page>',
        ], ['pages/home.page']));
        self::assertSame("1 page checked, 0 errors\n", $this->tester->getDisplay());
    }

    public function testGivesTheErrorsInTheOrderOfTheFiles(): void
    {
        $files = [];
        // Out of order: the finder gives them in order
        foreach (['d', 'b', 'f', 'a', 'e', 'c'] as $name) {
            $files["pages/{$name}.xml"] = "<page type=\"static\">\n<text>";
        }

        self::assertSame(Command::FAILURE, $this->lint($files, ['pages']));
        self::assertSame("6 pages checked, 6 errors\n", $this->tester->getDisplay());
        self::assertSame(
            ['a.xml', 'b.xml', 'c.xml', 'd.xml', 'e.xml', 'f.xml'],
            array_map(
                static fn(string $error): string => explode(' ', $error)[0],
                explode("\n", trim($this->tester->getErrorOutput())),
            ),
        );
    }

    public function testFailsWithTheErrorsOfThePages(): void
    {
        self::assertSame(Command::FAILURE, $this->lint([
            'pages/home.xml' => '<page type="static"><text>Home</text></page>',
            'pages/image.xml' => "<page type=\"template\">\n<image>missing.vdt</image></page>",
            'pages/broken.xml' => "<page type=\"static\">\n<text>",
        ], ['pages']));
        self::assertSame("3 pages checked, 2 errors\n", $this->tester->getDisplay());
        $errors = explode("\n", trim($this->tester->getErrorOutput()));
        self::assertCount(2, $errors);
        self::assertStringStartsWith('broken.xml line 2: ', $errors[0]);
        self::assertSame('image.xml line 2: <image>: Videotex file not found: pages/missing.vdt', $errors[1]);
    }

    public function testFailsOnAPictureThatScrolls(): void
    {
        self::assertSame(Command::FAILURE, $this->lint(
            [
                'pages/image.xml' => "<page type=\"static\">\n<image row=\"2\">scrolling.vdt</image></page>",
                // Roll mode, L1 on row 24, then CR LF and L2: the screen scrolls
                'pages/scrolling.vdt' => "\x1B\x3A\x69\x43\x1F\x58\x41L1\x0D\x0AL2",
            ],
            ['pages'],
        ));
        self::assertSame("1 page checked, 1 error\n", $this->tester->getDisplay());
        self::assertSame(
            "image.xml line 2: <image>: scrolling.vdt: Content that scrolls (roll mode) can't be moved: a Minitel scrolls the whole screen\n",
            $this->tester->getErrorOutput(),
        );
    }

    public function testFailsOnAPicturePast7Bits(): void
    {
        self::assertSame(Command::FAILURE, $this->lint(
            [
                'pages/image.xml' => "<page type=\"static\">\n<image row=\"2\" col=\"1\">pic.vdt</image></page>",
                // Latin-1 "AÁBé": the gateway would send "A?B?"
                'pages/pic.vdt' => "A\xC1B\xE9",
            ],
            ['pages'],
        ));
        self::assertSame("1 page checked, 1 error\n", $this->tester->getDisplay());
        self::assertSame(
            "image.xml line 2: <image>: pic.vdt: Videotex is sent in 7 bits: 0xC1 at offset 1, which the gateway would send as ?\n",
            $this->tester->getErrorOutput(),
        );
    }

    public function testReadsTheVideotexFilesOfThePagesWithItsReader(): void
    {
        self::assertSame(Command::SUCCESS, $this->lint([
            'pages/image.xml' => '<page type="template"><image>logo.vdt</image></page>',
            'pages/logo.vdt' => "\x0C",
        ], ['pages']));
        self::assertSame("1 page checked, 0 errors\n", $this->tester->getDisplay());
    }

    public function testReadsThePagesWithTheMessagesOfTheService(): void
    {
        $files = [
            'messages.xml' => '<messages><message name="greeting">Hello</message></messages>',
            'pages/home.xml' => '<page type="static"><message name="greeting">Hi</message></page>',
        ];

        self::assertSame(Command::FAILURE, $this->lint($files, ['pages']));
        self::assertStringContainsString(
            'name="greeting" is not a message of the service',
            $this->tester->getErrorOutput(),
        );

        self::assertSame(Command::SUCCESS, $this->lint($files, ['--messages', 'messages.xml', 'pages/home.xml']));
        self::assertSame("1 page checked, 0 errors\n", $this->tester->getDisplay());
    }

    public function testFailsOnAMalformedPlaceholderInAMessageOfAPage(): void
    {
        self::assertSame(Command::FAILURE, $this->lint([
            'pages/home.xml' => "<page type=\"static\">\n<message name=\"error\">Oops {{ not-a-name }}</message>\n<text>Hello</text></page>",
        ], ['pages']));
        self::assertSame("1 page checked, 1 error\n", $this->tester->getDisplay());
        self::assertSame(
            "home.xml line 2: <message>: {{ not-a-name }} is not a placeholder\n",
            $this->tester->getErrorOutput(),
        );
    }

    public function testFailsOnAMalformedPlaceholderInAText(): void
    {
        self::assertSame(Command::FAILURE, $this->lint([
            'pages/home.xml' => "<page type=\"template\">\n<text row=\"2\">Hi {{user-name}}</text></page>",
        ], ['pages']));
        self::assertSame(
            "home.xml line 2: <text>: {{user-name}} is not a placeholder\n",
            $this->tester->getErrorOutput(),
        );
    }

    public function testFailsOnATextThatDoesntFitItsRow(): void
    {
        self::assertSame(Command::FAILURE, $this->lint([
            'pages/home.xml' => "<page type=\"static\">\n<text row=\"1\" size=\"double-height\">Titre</text></page>",
        ], ['pages']));
        self::assertSame(
            "home.xml line 2: <text>: Text 'Titre' can't be two rows high on row 1: the Minitel draws it at normal height there\n",
            $this->tester->getErrorOutput(),
        );
    }

    /**
     * A misspelt attribute, or another tag's, is an error, as an unknown element is
     */
    public function testFailsOnUnknownAttributes(): void
    {
        self::assertSame(Command::FAILURE, $this->lint([
            'pages/home.xml' => "<page type=\"static\">\n<text row=\"1\" col=\"1\" colr=\"red\">HELLO</text></page>",
            'pages/logo.xml' => "<page type=\"static\">\n\n<image row=\"2\" file=\"x.vdt\">x.vdt</image></page>",
        ], ['pages']));
        self::assertSame("2 pages checked, 2 errors\n", $this->tester->getDisplay());
        self::assertSame(
            'home.xml line 2: <text>: unknown attribute "colr" (row, col, align, color, bg, size, fill)'
            . "\n"
            . 'logo.xml line 3: <image>: unknown attribute "file" (row, col)'
            . "\n",
            $this->tester->getErrorOutput(),
        );
    }

    public function testFailsOnAMalformedPlaceholderInTheMessagesFile(): void
    {
        self::assertSame(Command::FAILURE, $this->lint([
            'messages.xml' => "<messages>\n<message name=\"error\">Broken {{ 1bad }}</message></messages>",
            'pages/home.xml' => '<page type="static"><text>Hello</text></page>',
        ], ['--messages', 'messages.xml', 'pages/home.xml']));
        self::assertSame(
            "messages.xml line 2: <message>: {{ 1bad }} is not a placeholder\n",
            $this->tester->getErrorOutput(),
        );
    }

    public function testChecksAnXmlFileWithoutElementAsAPage(): void
    {
        self::assertSame(Command::FAILURE, $this->lint(['pages/empty.xml' => ''], ['pages']));
        self::assertSame("1 page checked, 1 error\n", $this->tester->getDisplay());
        // The parser's error, whose words depend on libxml's version
        try {
            (new PageXmlParser((new MessagesXmlParser())->defaults()))->parse('', baseDir: 'pages', name: 'empty.xml');
            self::fail('An empty file was parsed');
        } catch (PageXmlException $e) {
            self::assertStringStartsWith('empty.xml', $e->getMessage());
            self::assertSame($e->getMessage() . "\n", $this->tester->getErrorOutput());
        }
    }

    public function testChecksAFileWhoseRootElementIsNotClosedAsAPage(): void
    {
        self::assertSame(Command::FAILURE, $this->lint(['pages/broken.xml' => '<?xml version="1.0"?><'], ['pages']));
        self::assertSame("1 page checked, 1 error\n", $this->tester->getDisplay());
        self::assertStringStartsWith('broken.xml line 1: ', $this->tester->getErrorOutput());
    }

    public function testFailsOnAPageItCannotRead(): void
    {
        self::assertSame(Command::FAILURE, $this->lint(['pages/home.xml' => null], ['pages']));
        self::assertSame("1 page checked, 1 error\n", $this->tester->getDisplay());
        self::assertSame("pages/home.xml: file not found\n", $this->tester->getErrorOutput());
    }

    public function testFailsWithoutPage(): void
    {
        self::assertSame(Command::FAILURE, $this->lint(['pages/notes.txt' => 'not XML'], ['pages']));
        self::assertSame("No page found\n", $this->tester->getErrorOutput());
    }

    public function testFailsOnAPathNotFound(): void
    {
        self::assertSame(Command::FAILURE, $this->lint(['pages/home.xml' => '<page type="static"/>'], [
            'nope',
            'pages',
        ]));
        self::assertSame("1 page checked, 1 error\n", $this->tester->getDisplay());
        self::assertSame("nope: not found\n", $this->tester->getErrorOutput());
    }

    /**
     * @return iterable<string, array{bool}>
     */
    public static function libxmlErrorModes(): iterable
    {
        yield 'PHP warnings' => [false];
        yield 'internal errors' => [true];
    }

    #[DataProvider('libxmlErrorModes')]
    public function testLeavesLibxmlAsItFoundIt(bool $internalErrors): void
    {
        $previous = libxml_use_internal_errors($internalErrors);
        try {
            self::assertSame(Command::SUCCESS, $this->lint(
                [
                    'pages/home.xml' => '<page type="static"><text>Home</text></page>',
                    // Not a page, with an error libxml finds reading its root element (an unknown
                    // prefix), read last
                    'pages/sub/feed.xml' => '<atom:feed/>',
                ],
                ['pages'],
            ));
            self::assertSame($internalErrors, libxml_use_internal_errors($internalErrors));
            self::assertSame([], libxml_get_errors());
        } finally {
            libxml_use_internal_errors($previous);
        }
    }

    public function testReadsThePagesWithTheElementsOfTheService(): void
    {
        $files = [
            'pages/stars.xml' => '<page type="static"><stars count="3"/><text>Stars</text></page>',
            'pages/image.xml' => '<page type="static"><image>logo.vdt</image></page>',
            'pages/logo.vdt' => "\x0C",
        ];

        self::assertSame(Command::FAILURE, $this->lint($files, ['pages/stars.xml']));
        self::assertStringStartsWith('stars.xml line 1: ', $this->tester->getErrorOutput());

        // All the elements of the file: the framework's but <image>, and <stars>
        self::assertSame(Command::FAILURE, $this->lint($files, ['--elements', self::ELEMENTS . '/stars.php', 'pages']));
        self::assertSame("2 pages checked, 1 error\n", $this->tester->getDisplay());
        self::assertStringStartsWith('image.xml line 1: ', $this->tester->getErrorOutput());
        self::assertStringContainsString('<image>', $this->tester->getErrorOutput());
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function wrongElements(): iterable
    {
        $folder = self::ELEMENTS;
        yield 'file not found' => ["{$folder}/nope.php", "{$folder}/nope.php: file not found\n"];
        yield 'a folder' => [$folder, "{$folder}: file not found\n"];
        yield 'not elements' => [
            "{$folder}/not-elements.php",
            "{$folder}/not-elements.php: returns string, not a PageElements\n",
        ];
        yield 'no return' => ["{$folder}/no-return.php", "{$folder}/no-return.php: returns int, not a PageElements\n"];
    }

    #[DataProvider('wrongElements')]
    public function testFailsOnElementsItCannotUse(string $file, string $error): void
    {
        self::assertSame(Command::FAILURE, $this->lint(['pages/home.xml' => '<page type="static"/>'], [
            '--elements',
            $file,
            'pages',
        ]));
        self::assertSame('', $this->tester->getDisplay());
        self::assertSame($error, $this->tester->getErrorOutput());
    }

    public function testFailsOnAnElementsFileItCannotRead(): void
    {
        $file = (string) tempnam(sys_get_temp_dir(), prefix: 'elements');
        file_put_contents($file, data: '<?php return new MiniPaviService\Page\Parser\StandardElements();');
        chmod($file, permissions: 0o000);
        try {
            if (is_readable($file)) {
                self::markTestSkipped('Run as a user who reads any file (root)');
            }
            self::assertSame(Command::FAILURE, $this->lint(['pages/home.xml' => '<page type="static"/>'], [
                '--elements',
                $file,
                'pages',
            ]));
            self::assertSame("{$file}: file not found\n", $this->tester->getErrorOutput());
        } finally {
            unlink($file);
        }
    }

    public function testFailsOnElementsOfATagTakenTwice(): void
    {
        $file = self::ELEMENTS . '/clashing.php';

        self::assertSame(Command::FAILURE, $this->lint(['pages/home.xml' => '<page type="static"/>'], [
            '--elements',
            $file,
            'pages',
        ]));
        self::assertSame('', $this->tester->getDisplay());
        // The second element is an anonymous class, whose name ends with where it is declared
        self::assertStringStartsWith(
            "{$file}: Two elements <text>: MiniPaviService\\Page\\Parser\\Element\\TextBuilder and ",
            $this->tester->getErrorOutput(),
        );
    }

    public function testFailsOnAMessagesFileItCannotRead(): void
    {
        self::assertSame(Command::FAILURE, $this->lint([], ['--messages', 'nope.xml', 'pages']));
        self::assertSame("nope.xml: file not found\n", $this->tester->getErrorOutput());
    }

    public function testNeedsAPath(): void
    {
        $this->expectException(RuntimeException::class);

        $this->lint([], []);
    }

    /**
     * @param array<string, ?string> $files    content by path, null for a file that can't be read
     * @param list<string>           $arguments the command line
     */
    private function lint(array $files, array $arguments): int
    {
        $this->files = new MemoryFiles($files);
        $this->tester = new CommandTester(new LintCommand($this->files, $this->files));
        $input = [];
        $paths = [];
        for ($i = 0; $i < \count($arguments); $i++) {
            if (\in_array($arguments[$i], ['--messages', '--elements'], strict: true)) {
                $input[$arguments[$i]] = $arguments[++$i] ?? '';
                continue;
            }
            $paths[] = $arguments[$i];
        }

        if ($paths !== []) {
            $input['paths'] = $paths;
        }

        return $this->tester->execute($input, ['capture_stderr_separately' => true]);
    }
}
