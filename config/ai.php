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
    // Keep output concise to minimize token usage while extracting what the website is about.
    'max_output_tokens' => (int) env('AI_MAX_OUTPUT_TOKENS', 550),
    // Cap raw visible page text sent to the model (~600-700 input tokens instead of 15,000+).
    'max_input_chars' => (int) env('AI_MAX_INPUT_CHARS', 2500),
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
     * Built-in OpenAI-compatible provider presets surfaced in Super Admin Settings.
     */
    'presets' => [
        [
            'id' => 'qwen3.7-flash',
            'label' => 'Qwen3.7 Flash (Alibaba Cloud)',
            'provider' => 'Alibaba Cloud',
            'model' => 'qwen3.7-flash',
            'base_url' => 'https://dashscope-intl.aliyuncs.com/compatible-mode/v1',
            'pricing_label' => '~$0.030 in / $0.119 out per 1M',
            'notes' => 'Multimodal chat, extraction, and classification.',
        ],
        [
            'id' => 'glm-4.7-flashx',
            'label' => 'GLM-4.7-FlashX (Z.ai)',
            'provider' => 'Z.ai',
            'model' => 'glm-4.7-flashx',
            'base_url' => 'https://api.z.ai/api/paas/v4',
            'pricing_label' => '~$0.070 in / $0.400 out per 1M',
            'notes' => 'Coding, chat, translation, and structured tasks.',
        ],
        [
            'id' => 'gpt-6-luna',
            'label' => 'GPT-6 Luna (OpenAI)',
            'provider' => 'OpenAI',
            'model' => 'gpt-6-luna',
            'base_url' => 'https://api.openai.com/v1',
            'pricing_label' => '~$0.10 in / $0.50 out per 1M',
            'notes' => 'Cached input $0.01/1M; Batch API halves standard rates.',
        ],
        [
            'id' => 'deepseek-flash',
            'label' => 'DeepSeek V4 Flash (DeepSeek)',
            'provider' => 'DeepSeek',
            'model' => 'deepseek-flash',
            'base_url' => 'https://api.deepseek.com',
            'pricing_label' => '$0.15–$0.30 in / $0.60–$1.20 out per 1M',
            'notes' => 'Newest V4 Flash version. The lower price applies outside peak hours.',
        ],
        [
            'id' => 'deepseek-v4-pro',
            'label' => 'DeepSeek V4 Pro (DeepSeek)',
            'provider' => 'DeepSeek',
            'model' => 'deepseek-v4-pro',
            'base_url' => 'https://api.deepseek.com',
            'pricing_label' => '$0.66–$1.32 in / $1.98–$3.96 out per 1M',
            'notes' => 'Stronger V4 model for long articles. The lower price applies outside peak hours.',
        ],
        [
            'id' => 'ministral-3-3b',
            'label' => 'Ministral 3 3B (Mistral AI)',
            'provider' => 'Mistral AI',
            'model' => 'ministral-3-3b-latest',
            'base_url' => 'https://api.mistral.ai/v1',
            'pricing_label' => '~$0.100 in / $0.100 out per 1M',
            'notes' => 'Fast compact workloads and structured extraction.',
        ],
    ],

    /*
     * Price per 1,000,000 tokens in integer micro-dollars (1 USD = 1,000,000). Used for extraction_jobs.ai_cost_micros.
     * An unlisted model costs 0 and a warning is logged: add its price here.
     */
    'pricing' => [
        'qwen3.7-flash' => ['input' => 30_000, 'output' => 119_000],
        'glm-4.7-flashx' => ['input' => 70_000, 'output' => 400_000],
        'gpt-6-luna' => ['input' => 100_000, 'output' => 500_000],
        // DeepSeek charges half outside peak hours. The peak price is used, so a budget is never overspent (checked 2026-12-21).
        'deepseek-flash' => ['input' => 300_000, 'output' => 1_200_000],
        'deepseek-v4-flash' => ['input' => 300_000, 'output' => 1_200_000], // older name, still served by the Flash model
        'deepseek-v4-pro' => ['input' => 1_320_000, 'output' => 3_960_000],
        'deepseek-chat' => ['input' => 140_000, 'output' => 280_000],
        'ministral-3-3b-latest' => ['input' => 100_000, 'output' => 100_000],
        'ministral-3-3b' => ['input' => 100_000, 'output' => 100_000],
        'gpt-4o-mini' => ['input' => 150_000, 'output' => 600_000],
        'gpt-4o' => ['input' => 2_500_000, 'output' => 10_000_000],
        'gpt-4.1-mini' => ['input' => 400_000, 'output' => 1_600_000],
        'gpt-4.1' => ['input' => 2_000_000, 'output' => 8_000_000],
    ],
];
