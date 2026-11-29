<?php
/**
 * AI Integration Configuration (Template)
 *
 * Copy this file to config/ai.php and add your real API key on the server.
 * config/ai.php is git-ignored so credentials are never committed to GitHub.
 */

declare(strict_types=1);

return [
    // Supported providers: 'gemini' | 'openai'
    'provider'   => 'gemini',

    // Keep empty in git; set your server-side API key in config/ai.php
    'api_key'    => '',

    // Model identifier for the chosen provider (e.g. 'gemini-2.5-flash' or 'gpt-4o-mini')
    'model'      => 'gemini-2.5-flash',

    // Default max output tokens per request
    'max_tokens' => 300,

    // HTTP request timeout in seconds
    'timeout'            => 15,

    // App-wide daily cap across all AI endpoints and users/IPs
    'max_per_day_global' => 300,

    // Set to true in config/ai.php once api_key is configured; false uses offline mock mode
    'enabled'            => false,
];
