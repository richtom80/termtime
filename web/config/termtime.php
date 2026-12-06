<?php

return [
    // Requests per minute per device token on /api/v1.
    'api_rate_limit' => (int) env('TERMTIME_API_RATE_LIMIT', 240),

    // Redirect browsers to HTTPS and send HSTS (set true in production).
    'force_https' => (bool) env('TERMTIME_FORCE_HTTPS', false),
];
