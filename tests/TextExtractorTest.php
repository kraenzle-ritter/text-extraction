<?php

declare(strict_types=1);

namespace KraenzleRitter\TextExtraction\Tests;

use KraenzleRitter\FormatValidation\Tools;
use KraenzleRitter\TextExtraction\TextExtractionFailed;
use KraenzleRitter\TextExtraction\TextExtractor;

/**
 * The text of a file by its type, as Anton's `TextConvert::getText()` and
 * Lotte's `TextExtractor` had it (anton#636, #714, #715, #719).
 */
final class TextExtractorTest extends TestCase
{
    public function test_the_text_layer_of_a_pdf_is_read(): void
    {
        $this->requireTool('pdftotext');
        $pdf = $this->pdf('letter.pdf', 'Basel, 1933', 'Lieber Freund');

        $text = (new TextExtractor)->getText($pdf, 'application/pdf');

        $this->assertIsString($text);
        $this->assertStringContainsString('Basel, 1933', $text);
        $this->assertStringContainsString('Lieber Freund', $text);
    }

    public function test_a_pdf_whose_name_has_quotes_and_spaces_is_read(): void
    {
        $this->requireTool('pdftotext');
        $pdf = $this->pdf("Brief d'Anton \"1933\" ü.pdf", 'Basel, 1933');

        $this->assertStringContainsString('1933', (string) (new TextExtractor)->getText($pdf, 'application/pdf'));
    }

    public function test_hyphenation_in_a_pdf_is_joined(): void
    {
        $this->requireTool('pdftotext');
        $pdf = $this->pdf('hyphen.pdf', 'zum Familien-', 'anlass');

        $this->assertStringContainsString('Familienanlass', (string) (new TextExtractor)->getText($pdf, 'application/pdf'));
    }

    public function test_a_broken_pdf_fails_with_the_reason(): void
    {
        $this->requireTool('pdftotext');
        $pdf = $this->file('broken.pdf', 'not a pdf');

        $this->expectException(TextExtractionFailed::class);
        $this->expectExceptionMessage('pdftotext failed');

        (new TextExtractor)->getText($pdf, 'application/pdf');
    }

    public function test_without_pdftotext_a_pdf_fails(): void
    {
        Tools::configure(['pdftotext' => $this->workDir.'/no-such-binary']);
        $pdf = $this->file('a.pdf', '%PDF-1.4');

        $this->expectException(TextExtractionFailed::class);
        $this->expectExceptionMessage('pdftotext is not available');

        (new TextExtractor)->getText($pdf, 'application/pdf');
    }

    public function test_plain_text_is_decoded_by_the_recorded_encoding(): void
    {
        $latin1 = $this->file('a.txt', mb_convert_encoding("Grüsse aus Zürich\n", 'ISO-8859-1', 'UTF-8'));
        $csv = $this->file('a.csv', "Ort;Jahr\nZürich;1933\n");

        $this->assertSame("Grüsse aus Zürich\n", (new TextExtractor)->getText($latin1, 'text/plain', 'ISO-8859-1'));
        $this->assertSame("Ort;Jahr\nZürich;1933\n", (new TextExtractor)->getText($csv, 'text/csv'));
    }

    public function test_office_files_are_read_by_their_extension(): void
    {
        $docx = $this->docx('letter.docx', 'Grüsse aus Basel');

        $this->assertStringContainsString('Grüsse aus Basel', (string) (new TextExtractor)->getText($docx, 'application/vnd.openxmlformats-officedocument.wordprocessingml.document'));
        $this->assertStringContainsString('Grüsse aus Basel', (string) (new TextExtractor)->getText($docx, null), 'by the extension alone');
    }

    public function test_a_file_of_another_type_has_no_text(): void
    {
        $image = $this->file('a.png', 'png');

        $this->assertFalse((new TextExtractor)->getText($image, 'image/png'));
        $this->assertFalse((new TextExtractor)->getText($image, null));
    }

    public function test_a_missing_file_fails(): void
    {
        $this->expectException(TextExtractionFailed::class);
        $this->expectExceptionMessage('file is missing');

        (new TextExtractor)->getText($this->workDir.'/nothing.txt', 'text/plain');
    }

    public function test_which_files_have_text(): void
    {
        $this->assertTrue(TextExtractor::appliesTo('application/pdf', 'a.pdf'));
        $this->assertTrue(TextExtractor::appliesTo('text/plain', 'a.txt'));
        $this->assertTrue(TextExtractor::appliesTo('text/csv', 'a.csv'));
        $this->assertTrue(TextExtractor::appliesTo('application/octet-stream', 'Brief.ODT'), 'Office and OpenDocument by extension');
        $this->assertFalse(TextExtractor::appliesTo('application/msword', 'a.doc'), 'DOC only from its PDF access copy');
        $this->assertTrue(TextExtractor::appliesTo('application/msword', 'a.doc', hasPdfAccessCopy: true));
        $this->assertFalse(TextExtractor::appliesTo('image/tiff', 'a.tif'), 'an image only with OCR');
        $this->assertTrue(TextExtractor::appliesTo('image/tiff', 'a.tif', ocr: true));
        $this->assertFalse(TextExtractor::appliesTo('video/mp4', 'a.mp4', ocr: true, hasPdfAccessCopy: true));
        $this->assertFalse(TextExtractor::appliesTo(null, 'a'));
    }

    public function test_line_end_hyphenation_is_joined(): void
    {
        $this->assertSame(
            "Familienanlass\nDreikönig-Sternmarsch\n1914-\n1918",
            TextExtractor::joinHyphenation("Familien-\nanlass\nDreikönig-\nSternmarsch\n1914-\n1918"),
        );
        $this->assertSame('Fraktur und Schifffahrt', TextExtractor::joinHyphenation("Frak⸗\n  tur und Schiff¬\r\nfahrt"), 'double hyphen, OCR’s ¬, CRLF and indent');
        $this->assertSame('Trennung', TextExtractor::joinHyphenation("Tren\u{00AD}nung"), 'a soft hyphen is never part of a word');
        $this->assertSame('Basel-Stadt', TextExtractor::joinHyphenation("Basel\u{2010}\nStadt"), 'the Unicode hyphen before an upper-case letter becomes the plain one');
    }

    public function test_invalid_utf8_is_dropped(): void
    {
        $this->assertSame('Zürich', TextExtractor::toValidUtf8('Zürich'));
        $this->assertSame('', TextExtractor::toValidUtf8(''));
        $this->assertTrue(mb_check_encoding(TextExtractor::toValidUtf8("Z\xFCrich"), 'UTF-8'));
    }
}
