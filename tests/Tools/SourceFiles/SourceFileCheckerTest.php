<?php

namespace App\Tests\Tools\SourceFiles;

use App\Tools\SourceFiles\SourceFileChecker;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem;

final class SourceFileCheckerTest extends TestCase
{
    private const BOM = "\xEF\xBB\xBF";

    private string $root;

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir().'/source-file-checker-'.bin2hex(random_bytes(4));
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove($this->root);
    }

    public function testReportsByteOrderMark(): void
    {
        $this->givenFile('src/WithBom.php', self::BOM."<?php\n");
        $this->givenFile('templates/with_bom.html.twig', self::BOM."<p></p>\n");
        $this->givenFile('config/with_bom.yaml', self::BOM."a: 1\n");
        $this->givenFile('src/Clean.php', "<?php\n");
        $this->givenFile('vendor/lib/WithBom.php', self::BOM."<?php\n");

        self::assertSame([
            'config/with_bom.yaml: BOM at the start of the file.',
            'src/WithBom.php: BOM at the start of the file.',
            'templates/with_bom.html.twig: BOM at the start of the file.',
        ], (new SourceFileChecker())->check($this->root));
    }

    public function testReportsTwigDateFormatWithSingleBackslash(): void
    {
        $this->givenFile('templates/entry.html.twig', <<<'TWIG'
            <time datetime="{{ entry.occurredAt|date('Y-m-d\\TH:i') }}">
                {{ entry.occurredAt|date('Y-m-d\TH:i') }}
                {{ entry.occurredAt|date("Y-m-d\TH:i", 'Europe/Warsaw') }}
                {{ date(entry.occurredAt)|date('d.m.Y H:i') }}
            </time>
            TWIG);

        self::assertSame([
            'templates/entry.html.twig:2: a single backslash in a date() format disappears; write \\\\T instead of \\T.',
            'templates/entry.html.twig:3: a single backslash in a date() format disappears; write \\\\T instead of \\T.',
        ], (new SourceFileChecker())->check($this->root));
    }

    private function givenFile(string $path, string $contents): void
    {
        (new Filesystem())->dumpFile($this->root.'/'.$path, $contents);
    }
}
