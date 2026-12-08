<?php

declare(strict_types=1);

namespace KraenzleRitter\TextExtraction;

use KraenzleRitter\FormatValidation\Tools;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;
use Symfony\Component\Process\Exception\ProcessTimedOutException;
use Symfony\Component\Process\Process;

/**
 * The text OCR finds in a scan or an image: ocrmypdf with `--sidecar`, pages
 * that have text skipped (`--skip-text`). The master is read only, through a
 * link in a work folder of its own; the PDF ocrmypdf writes is thrown away
 * and the folder removed. An image without a credible resolution is read
 * again at 300 dpi.
 *
 * For text, not for a searchable PDF: an application that keeps the PDF
 * ocrmypdf writes (Anton's preingest) runs it itself.
 */
final class Ocr
{
    /** Images ocrmypdf takes (through img2pdf). */
    public const Images = ['image/jpeg', 'image/png', 'image/tiff', 'image/jp2', 'image/jpx', 'image/gif', 'image/bmp', 'image/x-ms-bmp'];

    public const DefaultLanguages = 'deu+eng+fra+ita';

    public const DefaultTimeout = 1800;

    /**
     * @param  string  $languages  Tesseract's, joined by «+»
     * @param  string|null  $workDir  where the work folder is made; null: the system's temporary folder
     */
    public function __construct(
        private readonly string $languages = self::DefaultLanguages,
        private readonly int $timeout = self::DefaultTimeout,
        private readonly ?string $workDir = null,
    ) {}

    /** Whether ocrmypdf takes a file of this type: a PDF or an image. */
    public static function takes(?string $mimeType): bool
    {
        return $mimeType === 'application/pdf' || self::isImage($mimeType);
    }

    public static function isImage(?string $mimeType): bool
    {
        return in_array($mimeType, self::Images, true);
    }

    /**
     * The text of a PDF or an image, hyphenation joined and the notes on
     * skipped pages left out.
     *
     * @param  bool  $image  whether the file is an image: it is then read again at 300 dpi where its resolution is not credible
     *
     * @throws TextExtractionFailed when the file is missing or ocrmypdf failed
     */
    public function text(string $file, bool $image = false): string
    {
        if (! is_file($file)) {
            throw new TextExtractionFailed("file is missing ({$file})");
        }
        $binary = Tools::find('ocrmypdf') ?? throw new TextExtractionFailed('ocrmypdf is not available on this host');

        $work = rtrim($this->workDir ?? sys_get_temp_dir(), '/').'/ocr-'.bin2hex(random_bytes(8));
        if (! @mkdir($work, 0770, true) && ! is_dir($work)) {
            throw new TextExtractionFailed("cannot make the work folder {$work}");
        }
        $input = $work.'/'.basename($file);
        if (! @symlink($file, $input)) {
            $input = $file;
        }

        try {
            $process = $this->run($binary, $input, $work, []);
            if (! $process->isSuccessful() && $image && preg_match('/dpi|resolution/i', $process->getErrorOutput().$process->getOutput()) === 1) {
                $process = $this->run($binary, $input, $work, ['--image-dpi', '300']);
            }
            if (! $process->isSuccessful() || ! is_file($work.'/sidecar.txt')) {
                throw new TextExtractionFailed('ocrmypdf failed (exit '.$process->getExitCode().'): '.mb_substr(trim($process->getErrorOutput().$process->getOutput()), -500));
            }

            $text = (string) file_get_contents($work.'/sidecar.txt');
        } finally {
            self::remove($work);
        }

        return TextExtractor::joinHyphenation(trim((string) preg_replace('/^\[OCR skipped on page\(s\) [^\]]*\]$/m', '', $text), " \t\n\r\0\x0B\x0C"));
    }

    /**
     * @param  list<string>  $extra
     */
    private function run(string $binary, string $input, string $work, array $extra): Process
    {
        @unlink($work.'/sidecar.txt');
        $process = new Process([
            $binary,
            '-l', $this->languages,
            '--output-type', 'pdf',
            '--sidecar', $work.'/sidecar.txt',
            '--skip-text',
            '--optimize', '0',
            ...$extra,
            $input,
            $work.'/ocr.pdf',
        ], $work);
        $process->setTimeout($this->timeout);
        try {
            $process->run();
        } catch (ProcessTimedOutException) {
            throw new TextExtractionFailed("ocrmypdf timed out after {$this->timeout} s");
        }

        return $process;
    }

    private static function remove(string $directory): void
    {
        if (! is_dir($directory)) {
            return;
        }
        $items = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($directory, RecursiveDirectoryIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($items as $item) {
            /** @var SplFileInfo $item */
            $item->isDir() && ! $item->isLink() ? @rmdir($item->getPathname()) : @unlink($item->getPathname());
        }
        @rmdir($directory);
    }
}
