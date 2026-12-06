<?php

return [
    // Requests per minute per device token on /api/v1.
    'api_rate_limit' => (int) env('TERMTIME_API_RATE_LIMIT', 240),
];
