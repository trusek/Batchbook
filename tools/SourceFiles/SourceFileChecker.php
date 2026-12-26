<?php

namespace App\Tools\SourceFiles;

/**
 * Checks the project's source files for errors that linters do not catch.
 *
 * - BOM at the start of *.php, *.twig, *.yaml/*.yml files (PHP with a BOM does not work).
 * - Twig: a letter preceded by a single backslash in a date() format, e.g. date('Y-m-d\TH:i').
 */
final class SourceFileChecker
{
    private const BOM = "\xEF\xBB\xBF";

    private const EXTENSIONS = ['php', 'twig', 'yaml', 'yml'];

    /** Directories with code from outside the project or generated code. */
    private const SKIPPED_DIRECTORIES = ['.git', 'vendor', 'var', 'node_modules'];

    /**
     * @return list<string> violations as "path: description", sorted by path
     */
    public function check(string $root): array
    {
        $files = iterator_to_array($this->files($root));
        asort($files);
        $violations = [];

        foreach ($files as $path => $relativePath) {
            $contents = (string) file_get_contents($path);

            if (str_starts_with($contents, self::BOM)) {
                $violations[] = sprintf('%s: BOM at the start of the file.', $relativePath);
            }

            if (str_ends_with($relativePath, '.twig')) {
                foreach ($this->twigDateEscapes($contents) as [$line, $letter]) {
                    $violations[] = sprintf('%s:%d: a single backslash in a date() format disappears; write \\\\%s instead of \\%3$s.', $relativePath, $line, $letter);
                }
            }
        }

        return $violations;
    }

    /**
     * Twig swallows a single backslash in a literal, so date('Y-m-d\TH:i')
     * prints the time zone instead of the letter T. An escape in the format needs \\.
     *
     * @return list<array{int, string}> [line number, letter after the backslash]
     */
    private function twigDateEscapes(string $contents): array
    {
        preg_match_all(
            '/\bdate\(\s*([\'"])((?:(?!\1)[^\\\\]|\\\\.)*)\1/s',
            $contents,
            $matches,
            PREG_SET_ORDER | PREG_OFFSET_CAPTURE,
        );

        $escapes = [];
        foreach ($matches as $match) {
            // "\x" pairs from the left: "\\" is an escaped backslash, "\T" is an escape swallowed by Twig.
            preg_match_all('/\\\\(.)/s', $match[2][0], $pairs);
            foreach ($pairs[1] as $escaped) {
                if (ctype_alpha($escaped)) {
                    $escapes[] = [substr_count($contents, "\n", 0, $match[0][1]) + 1, $escaped];
                }
            }
        }

        return $escapes;
    }

    /**
     * @return iterable<string, string> full path => path relative to $root
     */
    private function files(string $root): iterable
    {
        $filtered = new \RecursiveCallbackFilterIterator(
            new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS),
            static fn (\SplFileInfo $file): bool => !$file->isDir() || !in_array($file->getFilename(), self::SKIPPED_DIRECTORIES, true),
        );

        /** @var \SplFileInfo $file */
        foreach (new \RecursiveIteratorIterator($filtered) as $file) {
            if (in_array($file->getExtension(), self::EXTENSIONS, true)) {
                $path = $file->getPathname();
                yield $path => str_replace('\\', '/', substr($path, strlen($root) + 1));
            }
        }
    }
}
