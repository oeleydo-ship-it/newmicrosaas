<?php

namespace App\Domain\Extraction\Exceptions;

/**
 * Thrown at a pipeline stage boundary when the submitter cancelled while the job was running. NOT an ExtractionException:
 * it is neither a failure nor a retry, RunExtraction swallows it and the job exits without writing anything further.
 */
class SubmissionCancelledException extends \RuntimeException
{
    public function __construct()
    {
        parent::__construct('The submission was cancelled while it was being analyzed.');
    }
}
