<?php

declare(strict_types=1);

namespace KraenzleRitter\TextExtraction\Tests;

use KraenzleRitter\FormatValidation\Tools;
use KraenzleRitter\TextExtraction\Ocr;
use KraenzleRitter\TextExtraction\TextExtractionFailed;

/**
 * The text OCR finds in a scan or an image (ocrmypdf `--sidecar`), as Lotte's
 * `TextExtractor::ocr()` had it: the master is read only, the PDF ocrmypdf
 * writes is thrown away, the work folder removed.
 */
final class OcrTest extends TestCase
{
    public function test_an_image_and_a_scan_get_their_text_and_the_master_stays_as_it_is(): void
    {
        $this->requireTool('ocrmypdf');
        $image = $this->scan('png');
        $pdf = $this->scan('pdf');
        $before = [md5_file($image), md5_file($pdf)];
        $ocr = new Ocr(languages: 'eng', workDir: $this->workDir.'/ocr');

        $this->assertStringContainsString('Tortoise Lotte', $ocr->text($image, image: true));
        $this->assertStringContainsString('Tortoise Lotte', $ocr->text($pdf));

        $this->assertSame($before, [md5_file($image), md5_file($pdf)]);
        $this->assertSame([], $this->entries($this->workDir.'/ocr'), 'the work folder is removed');
    }

    public function test_an_image_without_a_credible_resolution_is_read_at_300_dpi(): void
    {
        $this->requireTool('ocrmypdf');
        $image = $this->scan('png', dpi: false);

        $this->assertStringContainsString('Tortoise Lotte', (new Ocr(languages: 'eng', workDir: $this->workDir))->text($image, image: true));
    }

    public function test_pages_with_text_are_skipped_without_a_note_in_the_text(): void
    {
        $this->requireTool('ocrmypdf');
        $pdf = $this->pdf('text.pdf', 'Basel, 1933');

        $text = (new Ocr(languages: 'eng', workDir: $this->workDir))->text($pdf);

        $this->assertStringNotContainsString('OCR skipped', $text);
    }

    public function test_a_failure_says_why_and_leaves_no_work_folder(): void
    {
        $this->requireTool('ocrmypdf');
        $broken = $this->file('broken.pdf', 'not a pdf');

        try {
            (new Ocr(languages: 'eng', workDir: $this->workDir.'/ocr'))->text($broken);
            $this->fail('no exception');
        } catch (TextExtractionFailed $e) {
            $this->assertStringStartsWith('ocrmypdf failed (exit ', $e->getMessage());
        }
        $this->assertSame([], $this->entries($this->workDir.'/ocr'));
    }

    public function test_without_ocrmypdf_ocr_fails(): void
    {
        Tools::configure(['ocrmypdf' => $this->workDir.'/no-such-binary']);

        $this->expectException(TextExtractionFailed::class);
        $this->expectExceptionMessage('ocrmypdf is not available');

        (new Ocr(workDir: $this->workDir))->text($this->file('a.pdf', '%PDF-1.4'));
    }

    public function test_a_missing_file_fails(): void
    {
        $this->expectException(TextExtractionFailed::class);
        $this->expectExceptionMessage('file is missing');

        (new Ocr(workDir: $this->workDir))->text($this->workDir.'/nothing.pdf');
    }

    public function test_which_files_ocr_takes(): void
    {
        $this->assertTrue(Ocr::takes('application/pdf'));
        $this->assertTrue(Ocr::takes('image/tiff'));
        $this->assertTrue(Ocr::takes('image/jp2'));
        $this->assertFalse(Ocr::takes('image/heic'));
        $this->assertFalse(Ocr::takes('text/plain'));
        $this->assertFalse(Ocr::takes(null));
        $this->assertTrue(Ocr::isImage('image/png'));
        $this->assertFalse(Ocr::isImage('application/pdf'));
    }
}
