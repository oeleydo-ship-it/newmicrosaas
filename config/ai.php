<?php

return [
    /*
     * Which AiClient implementation the extraction pipeline uses: "openai" or "fake".
     * Unset defaults to "fake" ONLY in the local and testing environments; in any other environment a missing or
     * unknown driver is a configuration error and extraction fails with reason `ai_not_configured`.
     */
    'driver' => env('AI_DRIVER') ?: (in_array(env('APP_ENV', 'production'), ['local', 'testing'], true) ? 'fake' : null),

    // Feature flag for POST /search/ai and the AI search toggle in SearchBox (overridable via platform_settings `ai_search_enabled`).
    'search_enabled' => (bool) env('AI_SEARCH_ENABLED', true),

    'model' => env('AI_MODEL', 'gpt-4o-mini'),
    'temperature' => (float) env('AI_TEMPERATURE', 0.2),
    'max_output_tokens' => (int) env('AI_MAX_OUTPUT_TOKENS', 1500),
    'timeout' => (int) env('AI_TIMEOUT', 45),

    // Hard ceiling of tokens (in + out) one submission may consume across all attempts. Also bounds the prompt size.
    'max_tokens_per_submission' => (int) env('AI_MAX_TOKENS_PER_SUBMISSION', 20000),

    // Optional extra trusted system instructions configured by Super Admin for website enrichment.
    'enrichment_instructions' => env('AI_ENRICHMENT_INSTRUCTIONS', ''),

    // Secret: read from env or encrypted platform_settings (Super Admin only). Never logged, never sent to the frontend.
    'openai' => [
        'api_key' => env('OPENAI_API_KEY'),
        'base_url' => env('OPENAI_BASE_URL'),
    ],

    /*
     * Price per 1,000,000 tokens in integer micro-dollars (1 USD = 1,000,000). Used for extraction_jobs.ai_cost_micros.
     * An unlisted model costs 0 and a warning is logged: add its price here.
     */
    'pricing' => [
        'gpt-4o-mini' => ['input' => 150_000, 'output' => 600_000],
        'gpt-4o' => ['input' => 2_500_000, 'output' => 10_000_000],
        'gpt-4.1-mini' => ['input' => 400_000, 'output' => 1_600_000],
        'gpt-4.1' => ['input' => 2_000_000, 'output' => 8_000_000],
    ],
];
