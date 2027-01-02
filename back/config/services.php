<?php

$openAiModel = trim((string) env('OPENAI_MODEL', 'gpt-5.6-luna'));
$openAiModel = match ($openAiModel) {
    '' => 'gpt-5.6-luna',
    default => $openAiModel,
};

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Mailgun, Postmark, AWS and more. This file provides the de facto
    | location for this type of information, allowing packages to have a
    | conventional file to locate the various service credentials.
    |
    */

    'postmark' => [
        'key' => env('POSTMARK_API_KEY'),
    ],

    'resend' => [
        'key' => env('RESEND_API_KEY'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    'openai' => [
        'desk_input_rate' => env('AI_DESK_INPUT_USD_PER_MILLION'),
        'desk_output_rate' => env('AI_DESK_OUTPUT_USD_PER_MILLION'),
        'desk_daily_requests' => env('AI_DESK_DAILY_REQUESTS', 0),
        'public_daily_requests' => env('AI_PUBLIC_DAILY_REQUESTS', 0),
        'enabled' => env('AI_ASSISTANT_ENABLED', false),
        'api_key' => env('OPENAI_API_KEY'),
        'model' => $openAiModel,
        'max_output_tokens' => env('OPENAI_MAX_OUTPUT_TOKENS', 12000),
        'planner_enabled' => env('AI_CAMERA_PLANNER_ENABLED', false),
        'planner_model' => env('OPENAI_PLANNER_MODEL', 'gpt-4.1-mini'),
    ],

];
