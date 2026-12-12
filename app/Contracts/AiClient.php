<?php

namespace App\Contracts;

use App\Domain\Extraction\Data\AiResult;
use App\Domain\Extraction\Data\ExtractedContent;
use App\Domain\Extraction\Data\ExtractedMetadata;
use App\Domain\Extraction\Exceptions\AiNotConfiguredException;
use App\Domain\Extraction\Exceptions\AiTransientException;
use App\Domain\Extraction\Exceptions\ExtractionException;

interface AiClient
{
    /**
     * Cheap configuration check (no network). The pipeline calls it before fetching anything so a missing key fails fast.
     *
     * @throws AiNotConfiguredException
     */
    public function assertConfigured(): void;

    /**
     * Ask the model for listing data. The input has ALREADY been sanitized by AiInputSanitizer. The returned data is
     * raw and UNVALIDATED: the caller must pass it through ListingSchema::validate().
     *
     * @throws AiTransientException 429/5xx/timeouts (retryable)
     * @throws AiNotConfiguredException missing key / driver (terminal)
     * @throws ExtractionException any other terminal provider failure
     */
    public function generateListing(ExtractedContent $content, ExtractedMetadata $meta): AiResult;
}
