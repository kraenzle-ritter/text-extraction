# kraenzle-ritter/text-extraction

[![CI](https://github.com/kraenzle-ritter/text-extraction/actions/workflows/ci.yml/badge.svg)](https://github.com/kraenzle-ritter/text-extraction/actions/workflows/ci.yml)
[![Latest Version](https://img.shields.io/packagist/v/kraenzle-ritter/text-extraction)](https://packagist.org/packages/kraenzle-ritter/text-extraction)
[![Downloads](https://img.shields.io/packagist/dt/kraenzle-ritter/text-extraction)](https://packagist.org/packages/kraenzle-ritter/text-extraction)
[![License](https://img.shields.io/github/license/kraenzle-ritter/text-extraction)](LICENSE)
[![PHP Version](https://img.shields.io/badge/PHP-8.2%2B-blue)](https://www.php.net/)

The text of archival masters, as written, in UTF-8: for a fulltext index or a text file beside the master. Used by Anton and Lotte (Kraenzle & Ritter), which kept a copy each before (archive-service D12). Plain-text characteristics and tool paths come from [kraenzle-ritter/format-validation](https://github.com/kraenzle-ritter/format-validation).

| File | Read with |
|---|---|
| PDF | its text layer (pdftotext); empty without one |
| plain text, CSV | decoded by the encoding recorded for it (format-validation's `TextCharacteristics`) |
| DOCX, PPTX, XLSX, ODT, ODS, ODP (by extension) | office2text |
| DOC, RTF, PPT | their PDF access copy, passed by the caller as a PDF |
| scan (PDF without text), image | OCR: ocrmypdf `--sidecar`, `--skip-text` |

Words split at a line end are joined again («Familien-↵anlass» → «Familienanlass»; «Dreikönig-↵Sternmarsch» keeps its hyphen; «1914-↵1918» stays), with the plain and the Unicode hyphen, Fraktur's «⸗», OCR's «¬» and the soft hyphen. Nothing else is changed: lower-casing, folding and word lists are a search index's.

```php
use KraenzleRitter\TextExtraction\Ocr;
use KraenzleRitter\TextExtraction\TextExtractionFailed;
use KraenzleRitter\TextExtraction\TextExtractor;

TextExtractor::appliesTo($mimeType, $fileName, ocr: true, hasPdfAccessCopy: $webPdf !== null);

$extractor = new TextExtractor(pdftotextTimeout: 300);
$ocr = new Ocr(languages: 'deu+eng+fra+ita', timeout: 1800, workDir: '/srv/work/ocr');

try {
    $text = $extractor->getText($master, $mimeType, $encoding);      // false: no reader for this type
    if ($text === false && in_array($mimeType, TextExtractor::FromPdfAccessCopy, true)) {
        $text = $extractor->getText($webPdf, 'application/pdf');
    }
    if ($mimeType === 'application/pdf' && trim((string) $text) === '' || Ocr::isImage($mimeType)) {
        $text = $ocr->text($master, image: Ocr::isImage($mimeType));
    }
} catch (TextExtractionFailed $e) {
    $e->getMessage();                                                  // «pdftotext failed: …», «ocrmypdf timed out after 1800 s»
}

TextExtractor::toValidUtf8($text);                                     // drop invalid byte sequences
```

The MIME type is the caller's, and so is the encoding of plain text (as format-validation measured it; null: detected). Whether a customer gets OCR, and where the text goes, is the application's.

OCR reads the master through a link in a work folder of its own (`ocr-<hex>` in `workDir`, else the system's temporary folder) and removes the folder afterwards; the PDF ocrmypdf writes is thrown away. An image whose resolution ocrmypdf does not believe is read again at 300 dpi. An application that wants the searchable PDF (Anton's preingest) runs ocrmypdf itself.

Programs are found by format-validation's `Tools`, so a configured path counts; a missing one is a `TextExtractionFailed` that says so.

## Requirements

PHP 8.2+ with mbstring; pdftotext (poppler-utils) and, for OCR, ocrmypdf with the Tesseract languages asked for.

## Tests

```bash
composer install
composer test
composer analyse
```

A test whose tool is missing is marked incomplete. The files the tests read (PDF, DOCX, scans) are made by the tests; the scans need ImageMagick.

## License

MIT
