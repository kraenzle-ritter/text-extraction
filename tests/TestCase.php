<?php

declare(strict_types=1);

namespace KraenzleRitter\TextExtraction\Tests;

use KraenzleRitter\FormatValidation\Tools;
use PHPUnit\Framework\TestCase as PHPUnitTestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;
use Symfony\Component\Process\ExecutableFinder;
use Symfony\Component\Process\Process;
use ZipArchive;

/**
 * A working folder for a test, removed afterwards; tools found on the PATH
 * only. A test that needs a tool is incomplete without it. The files a test
 * reads are made here, so the package carries no fixtures.
 */
abstract class TestCase extends PHPUnitTestCase
{
    protected string $workDir;

    protected function setUp(): void
    {
        parent::setUp();
        Tools::reset();
        $this->workDir = sys_get_temp_dir().'/text-extraction-'.uniqid();
        mkdir($this->workDir, 0777, true);
    }

    protected function tearDown(): void
    {
        Tools::reset();
        $this->remove($this->workDir);
        parent::tearDown();
    }

    protected function requireTool(string $name): void
    {
        if ((new ExecutableFinder)->find($name) === null) {
            $this->markTestIncomplete("{$name} not installed");
        }
    }

    protected function file(string $name, string $content): string
    {
        $path = $this->workDir.'/'.$name;
        if (! is_dir(dirname($path))) {
            mkdir(dirname($path), 0777, true);
        }
        file_put_contents($path, $content);

        return $path;
    }

    /** @return list<string> the entries of a folder */
    protected function entries(string $directory): array
    {
        return array_values(array_diff(scandir($directory) ?: [], ['.', '..']));
    }

    /** A one-page PDF with a text layer, one line a string. */
    protected function pdf(string $name, string ...$lines): string
    {
        $stream = "BT /F1 12 Tf 72 720 Td 14 TL\n";
        foreach ($lines as $line) {
            $stream .= '('.addcslashes($line, '()\\').") Tj T*\n";
        }
        $stream .= 'ET';
        $objects = [
            '<< /Type /Catalog /Pages 2 0 R >>',
            '<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
            '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 612 792] /Contents 4 0 R /Resources << /Font << /F1 5 0 R >> >> >>',
            '<< /Length '.strlen($stream)." >>\nstream\n{$stream}\nendstream",
            '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>',
        ];
        $pdf = "%PDF-1.4\n";
        $offsets = [];
        foreach ($objects as $i => $object) {
            $offsets[] = strlen($pdf);
            $pdf .= ($i + 1)." 0 obj\n{$object}\nendobj\n";
        }
        $xref = strlen($pdf);
        $pdf .= 'xref'."\n0 ".(count($objects) + 1)."\n0000000000 65535 f \n";
        foreach ($offsets as $offset) {
            $pdf .= sprintf("%010d 00000 n \n", $offset);
        }
        $pdf .= 'trailer << /Size '.(count($objects) + 1)." /Root 1 0 R >>\nstartxref\n{$xref}\n%%EOF\n";

        return $this->file($name, $pdf);
    }

    /** A DOCX with one paragraph. */
    protected function docx(string $name, string $text): string
    {
        $path = $this->workDir.'/'.$name;
        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::CREATE);
        $zip->addFromString('[Content_Types].xml', '<?xml version="1.0" encoding="UTF-8"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/word/document.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.document.main+xml"/></Types>');
        $zip->addFromString('_rels/.rels', '<?xml version="1.0" encoding="UTF-8"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="word/document.xml"/></Relationships>');
        $zip->addFromString('word/document.xml', '<?xml version="1.0" encoding="UTF-8"?><w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"><w:body><w:p><w:r><w:t>'.htmlspecialchars($text, ENT_XML1).'</w:t></w:r></w:p></w:body></w:document>');
        $zip->close();

        return $path;
    }

    /** An image of a line of text, as a scan would be; as PDF without a text layer. */
    protected function scan(string $extension, bool $dpi = true): string
    {
        $magick = (new ExecutableFinder)->find('magick') ?? (new ExecutableFinder)->find('convert');
        if ($magick === null) {
            $this->markTestIncomplete('ImageMagick not installed');
        }
        $path = $this->workDir.'/'.uniqid().'.'.$extension;
        (new Process([$magick, '-size', '1400x300', 'xc:white', '-fill', 'black', '-pointsize', '80', '-annotate', '+40+180', 'Tortoise Lotte 1933', ...($dpi ? ['-units', 'PixelsPerInch', '-density', '300'] : []), $path]))->mustRun();

        return $path;
    }

    protected function remove(string $directory): void
    {
        if (! is_dir($directory)) {
            return;
        }
        $items = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($directory, RecursiveDirectoryIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($items as $item) {
            /** @var SplFileInfo $item */
            $item->isDir() && ! $item->isLink() ? rmdir($item->getPathname()) : unlink($item->getPathname());
        }
        rmdir($directory);
    }
}
