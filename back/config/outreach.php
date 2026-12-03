<?php

return [
    'enabled' => filter_var(env('OUTREACH_ENABLED', true), FILTER_VALIDATE_BOOL),

    'mailer' => env('OUTREACH_MAILER'),

    'from_address' => env('OUTREACH_FROM_ADDRESS', env('MAIL_FROM_ADDRESS', 'info@safetech.ge')),

    'from_name' => env('OUTREACH_FROM_NAME', env('MAIL_FROM_NAME', 'SafeTech Georgia')),

    'reply_to' => env('OUTREACH_REPLY_TO', env('OUTREACH_FROM_ADDRESS', env('MAIL_FROM_ADDRESS', 'info@safetech.ge'))),

    'daily_limit' => max(1, (int) env('OUTREACH_DAILY_LIMIT', 15)),

    'delay_min_seconds' => max(0, (int) env('OUTREACH_DELAY_MIN_SECONDS', 45)),

    'delay_max_seconds' => max(0, (int) env('OUTREACH_DELAY_MAX_SECONDS', 90)),
];
