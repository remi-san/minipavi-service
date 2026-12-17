<?php

declare(strict_types=1);

namespace MiniPaviService\Page\Parser;

use MiniPaviService\InvalidValueException;
use MiniPaviService\Io\FileReader;
use MiniPaviService\Io\Files;
use MiniPaviService\Page\Building\PageXmlException;
use MiniPaviService\Vdt\Vdt;

/**
 * Videotex files of a page (<background>, <image>): in its folder or its subfolders only,
 * since in a template the file name may come from the data. Each file is read once, whichever
 * element reads it: a template builds its elements again at each display.
 */
final class PageFiles
{
    /** @var array<string, Vdt> Videotex content of the files read, by path */
    private array $contents = [];

    /**
     * @param string $baseDir folder of the page
     * @param FileReader $files reads the Videotex files
     */
    public function __construct(
        private readonly string $baseDir,
        private readonly FileReader $files = new Files(),
    ) {}

    /**
     * Path of a file named relative to the page's folder (e.g. images/logo.vdt)
     *
     * @throws PageXmlException for no file, or one outside the page's folder
     */
    public function path(string $file): string
    {
        return $this->pathOf(self::name($file));
    }

    /**
     * Videotex content of a file named relative to the page's folder, read the first time only
     *
     * @throws PageXmlException for no file, one outside the page's folder, one that can't be
     *                          read, or one new Vdt() refuses (a byte from 0x80), naming it
     */
    public function read(string $file): Vdt
    {
        $name = self::name($file);
        $path = $this->pathOf($name);

        return $this->contents[$path] ??= $this->vdt($name, $path);
    }

    /**
     * Path of a file named as name() gives it
     */
    private function pathOf(string $name): string
    {
        return $this->baseDir . '/' . $name;
    }

    /**
     * The file's name, as its errors give it: relative to the page's folder, without the
     * spaces around it
     *
     * @throws PageXmlException for no file, or one outside the page's folder
     */
    private static function name(string $file): string
    {
        $file = trim($file);
        if ($file === '') {
            throw new PageXmlException('the file is missing');
        }
        // Either separator, as on Windows
        $path = str_replace('\\', replace: '/', subject: $file);
        if (
            str_starts_with($path, '/')
            // A Windows drive (C:/..., or C:... relative to its current folder)
            || preg_match('/^[a-z]:/i', $path) === 1
            || \in_array('..', explode('/', $path), strict: true)
        ) {
            throw new PageXmlException("{$file}: only files from the page's folder or its subfolders");
        }

        return $file;
    }

    /**
     * Videotex content of the file at path
     *
     * @throws PageXmlException for a file that can't be read, or one new Vdt() refuses, naming
     *                          it
     */
    private function vdt(string $file, string $path): Vdt
    {
        $bytes = $this->files->read($path) ?? throw new PageXmlException("Videotex file not found: {$path}");
        try {
            return new Vdt($bytes);
        } catch (InvalidValueException $e) {
            throw new PageXmlException("{$file}: {$e->getMessage()}", previous: $e);
        }
    }
}
