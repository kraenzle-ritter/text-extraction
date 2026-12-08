<?php

declare(strict_types=1);

namespace KraenzleRitter\TextExtraction;

use RuntimeException;

/** A file had text to get, but a tool failed or was missing; the message says why. */
final class TextExtractionFailed extends RuntimeException {}
