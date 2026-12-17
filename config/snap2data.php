<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | Models and prices
    |--------------------------------------------------------------------------
    |
    | Prices are in nanodollars per token (1 USD = 1_000_000_000 n$), so every
    | cost in the app is an integer. $0.10 / MTok = 100 n$ per token.
    | Prices change: keep them here, never in code.
    |
    */

    'models' => [
        'haiku' => [
            'id' => env('SNAP2DATA_HAIKU_MODEL', 'claude-haiku-5-5'),
            'label' => 'Haiku 5.5',
            'input_nano_per_token' => 100,
            'output_nano_per_token' => 500,
        ],
        'sonnet' => [
            'id' => env('SNAP2DATA_SONNET_MODEL', 'claude-sonnet-5-5'),
            'label' => 'Sonnet 5.5',
            'input_nano_per_token' => 2_000,
            'output_nano_per_token' => 10_000,
        ],
        'opus' => [
            'id' => env('SNAP2DATA_OPUS_MODEL', 'claude-opus-5-5'),
            'label' => 'Opus 5.5',
            'input_nano_per_token' => 4_000,
            'output_nano_per_token' => 20_000,
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Claude call
    |--------------------------------------------------------------------------
    */

    'claude' => [
        'api_key' => env('ANTHROPIC_API_KEY'),
        'max_tokens' => (int) env('SNAP2DATA_MAX_TOKENS', 4096),
        // Thinking counts toward max_tokens on the 5.5 models; reading a document
        // needs little of it, so keep effort low and leave room for the JSON.
        'effort' => env('SNAP2DATA_EFFORT', 'low'),
        'timeout_seconds' => (float) env('SNAP2DATA_TIMEOUT', 60),
        // ClaudeExtractionClient retries 429 and 5xx (incl. 529 overloaded), only in
        // the first 30 s of a reading, and never a timeout. The SDK's own retries are off.
        'max_retries' => (int) env('SNAP2DATA_MAX_RETRIES', 2),
    ],

    /*
    |--------------------------------------------------------------------------
    | Upload / image intake
    |--------------------------------------------------------------------------
    */

    'image' => [
        'max_bytes' => 10 * 1024 * 1024,
        // Checked from the file header before any decoding (decompression bombs).
        'max_pixels' => 40_000_000,
        'max_long_edge' => (int) env('SNAP2DATA_MAX_LONG_EDGE', 1600),
        'jpeg_quality' => 85,
        // Upper bound used to reserve budget: image tokens at max_long_edge (square
        // worst case ≈ 1600² / 750 ≈ 3.4k) + instructions and schema.
        'reserve_input_tokens' => 5_000,
    ],

    /*
    |--------------------------------------------------------------------------
    | Cost protection
    |--------------------------------------------------------------------------
    */

    'budget' => [
        'daily_usd' => (float) env('SNAP2DATA_DAILY_BUDGET_USD', 1.00),
    ],

    'rate_limits' => [
        'uploads_per_hour' => (int) env('SNAP2DATA_UPLOADS_PER_HOUR', 5),
        'uploads_per_day' => (int) env('SNAP2DATA_UPLOADS_PER_DAY', 20),
        'validate_per_minute' => 120,
    ],

    /*
    |--------------------------------------------------------------------------
    | Job state
    |--------------------------------------------------------------------------
    |
    | Job status, result and the uploaded image live only in Redis and expire.
    |
    */

    'job_ttl_seconds' => 3600,
    'queue' => env('SNAP2DATA_QUEUE', 'extraction'),

    /*
    |--------------------------------------------------------------------------
    | Validation tolerances
    |--------------------------------------------------------------------------
    */

    'tolerances' => [
        'line_minor_units' => 1,
        'total_minor_units' => 5,
        'timesheet_line_minutes' => 5,
        'timesheet_total_minutes' => 5,
        'max_minutes_per_day' => 16 * 60,
    ],

    // Shows both readings, prompts and tokens in the UI. Never enable in public.
    'debug' => (bool) env('SNAP2DATA_DEBUG', false),

];
