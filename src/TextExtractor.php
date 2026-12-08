<?php

declare(strict_types=1);

namespace KraenzleRitter\TextExtraction;

use KraenzleRitter\FormatValidation\TextCharacteristics;
use KraenzleRitter\FormatValidation\Tools;
use Ottosmops\Office2text\Extract as OfficeExtract;
use Ottosmops\Pdftotext\Exceptions\CouldNotExtractText;
use Ottosmops\Pdftotext\Exceptions\PdftotextException;
use Ottosmops\Pdftotext\Exceptions\ProcessTimedOut;
use Ottosmops\Pdftotext\Extract as PdfExtract;
use Throwable;

/**
 * The text of a file as written, in UTF-8: a PDF's text layer (pdftotext),
 * plain text and CSV decoded by the encoding recorded for them (anton#715,
 * #719), Office and OpenDocument files by office2text (by extension; ODT
 * since anton#714, ODS and ODP since #719); words split at a line end joined
 * again (anton#636). No lower-casing, folding or word list: those are a
 * search index's.
 *
 * DOC, RTF and PPT have no reader of their own: their text is read from
 * their PDF access copy, which the caller passes as a PDF.
 */
final class TextExtractor
{
    /** Word processing and presentations whose text is read from the PDF access copy (anton#714, #719). */
    public const FromPdfAccessCopy = [
        'application/msword',
        'text/rtf',
        'application/rtf',
        'application/vnd.ms-powerpoint',
    ];

    /** Office and OpenDocument files office2text reads, by extension. */
    public const OfficeExtensions = ['docx', 'pptx', 'xlsx', 'odt', 'ods', 'odp'];

    public const DefaultPdftotextTimeout = 300;

    public function __construct(
        private readonly TextCharacteristics $text = new TextCharacteristics,
        private readonly int $pdftotextTimeout = self::DefaultPdftotextTimeout,
    ) {}

    /**
     * Whether a file of this type has text to get: a PDF, plain text, an
     * Office or OpenDocument file; a document read from its PDF access copy
     * where there is one; with OCR an image ocrmypdf takes.
     */
    public static function appliesTo(?string $mimeType, string $fileName, bool $ocr = false, bool $hasPdfAccessCopy = false): bool
    {
        return $mimeType === 'application/pdf'
            || in_array($mimeType, TextCharacteristics::MimeTypes, true)
            || in_array(strtolower(pathinfo($fileName, PATHINFO_EXTENSION)), self::OfficeExtensions, true)
            || ($hasPdfAccessCopy && in_array($mimeType, self::FromPdfAccessCopy, true))
            || ($ocr && Ocr::isImage($mimeType));
    }

    /**
     * The text of a file by its type, hyphenation joined; false where the
     * type has no reader here. A PDF without a text layer gives an empty
     * string: OCR is {@see Ocr}'s.
     *
     * @param  string|null  $encoding  of a plain text file, as recorded for it (anton#715); null: detected
     *
     * @throws TextExtractionFailed when the file is missing or a tool failed
     */
    public function getText(string $file, ?string $mimeType, ?string $encoding = null): string|false
    {
        if (! is_file($file)) {
            throw new TextExtractionFailed("file is missing ({$file})");
        }
        $extension = strtolower(pathinfo($file, PATHINFO_EXTENSION));

        $text = match (true) {
            $mimeType === 'application/pdf' => $this->pdfText($file),
            in_array($mimeType, TextCharacteristics::MimeTypes, true) => $this->text->toUtf8($file, $encoding),
            in_array($extension, self::OfficeExtensions, true) => $this->officeText($file),
            default => false,
        };

        return $text === false ? false : self::joinHyphenation($text);
    }

    /**
     * Join the words a typesetter split at the end of a line (anton#636):
     * a hyphen at the line end and a lower-case letter next make one word,
     * an upper-case letter next keeps the hyphen, a digit on either side is
     * left alone. Hyphens are the plain one, the Unicode hyphen, Fraktur's
     * double hyphen «⸗» (U+2E17), the «¬» of OCR programs, and the soft
     * hyphen, which is never part of a word. A pair like «Schiff-↵fahrt»
     * stays ambiguous; joined it is still the better mistake for a search.
     */
    public static function joinHyphenation(string $text): string
    {
        $hyphens = '\-\x{2010}\x{2E17}\x{00AC}\x{00AD}';

        $text = (string) preg_replace('/(\p{L})['.$hyphens.'][ \t]*\R[ \t]*(?=\p{Ll})/u', '$1', $text);
        $text = (string) preg_replace('/(\p{L})[\-\x{2010}\x{2E17}\x{00AC}][ \t]*\R[ \t]*(?=\p{Lu})/u', '$1-', $text);

        return str_replace("\u{00AD}", '', $text);
    }

    /** Drop byte sequences that are not valid UTF-8 (anton#382); valid text passes untouched. */
    public static function toValidUtf8(string $text): string
    {
        return $text === '' || mb_check_encoding($text, 'UTF-8') ? $text : (string) mb_convert_encoding($text, 'UTF-8', 'UTF-8');
    }

    /** The text layer of a PDF; empty when it has none. */
    private function pdfText(string $file): string
    {
        $binary = Tools::find('pdftotext') ?? throw new TextExtractionFailed('pdftotext is not available on this host');

        try {
            return (new PdfExtract($binary))
                ->timeout($this->pdftotextTimeout)
                ->pdf($file)
                ->text();
        } catch (ProcessTimedOut) {
            throw new TextExtractionFailed("pdftotext timed out after {$this->pdftotextTimeout} s");
        } catch (CouldNotExtractText $e) {
            throw new TextExtractionFailed('pdftotext failed: '.mb_substr($e->getErrorTail(), -500));
        } catch (PdftotextException $e) {
            throw new TextExtractionFailed('pdftotext failed: '.$e->getMessage());
        }
    }

    private function officeText(string $file): string
    {
        try {
            return (string) OfficeExtract::getText($file);
        } catch (Throwable $e) {
            throw new TextExtractionFailed('office2text failed: '.$e->getMessage());
        }
    }
}
