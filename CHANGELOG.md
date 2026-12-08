# Changelog

## [Unreleased]

## [0.1.0] - 2026-12-08

### Added

- `TextExtractor`: the text of a PDF (pdftotext), of plain text and CSV (by the recorded encoding), of Office and OpenDocument files (office2text); `appliesTo()`, `joinHyphenation()`, `toValidUtf8()`. From Lotte's `TextExtractor` and Anton's `TextConvert`.
- `Ocr`: the text of a scan or an image by ocrmypdf's sidecar, the master read only, an image read again at 300 dpi where its resolution is not credible. From Lotte's `TextExtractor::ocr()`.
- `TextExtractionFailed`: a missing file or tool, a tool that failed or timed out, with the reason.
