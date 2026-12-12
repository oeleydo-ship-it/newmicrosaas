<?php

namespace App\Domain\Extraction\Exceptions;

/** The per-submission token ceiling (config ai.max_tokens_per_submission) is used up. Terminal. */
class AiBudgetExceededException extends ExtractionException
{
    public function __construct()
    {
        parent::__construct('Per-submission AI token ceiling reached.', 'ai_budget_exceeded', 'We could not generate a listing for that website.');
    }
}
