<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Resend, Postmark, AWS, and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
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

    'deploy_runner' => [
        'url' => env('DEPLOY_RUNNER_URL'),
        'secret' => env('DEPLOY_RUNNER_SECRET'),
        'timeout' => (int) env('DEPLOY_RUNNER_TIMEOUT', 15),
    ],

    'ai_image' => [
        'default_provider' => env('AI_IMAGE_PROVIDER', 'google'),
        'default_model' => env('AI_IMAGE_MODEL', 'gemini-2.5-flash-image'),
        'timeout' => (int) env('AI_IMAGE_TIMEOUT', 120),
        'providers' => [
            'google' => [
                'label' => 'Google Gemini (via n8n)',
                'enabled' => true,
                'webhook_url' => env(
                    'AI_IMAGE_N8N_WEBHOOK_URL',
                    'http://n8n:5678/webhook/mitsuri-ai/generate-image-v1'
                ),
                'workflow_version' => 'image-v1',
                'default_model' => env('AI_IMAGE_MODEL', 'gemini-2.5-flash-image'),
                'models' => [
                    'gemini-2.5-flash-image' => 'Gemini 2.5 Flash Image (Recommended)',
                    'gemini-2.5-flash-image-preview' => 'Gemini 2.5 Flash Image Preview',
                    'gemini-3.1-flash-image-preview' => 'Gemini 3.1 Flash Image Preview',
                    'gemini-3-pro-image-preview' => 'Gemini 3 Pro Image Preview',
                ],
            ],
            'openai' => [
                'label' => 'ChatGPT / OpenAI (Tahap Selanjutnya)',
                'enabled' => false,
                'webhook_url' => env('AI_IMAGE_OPENAI_WEBHOOK_URL'),
                'workflow_version' => 'openai-image-v1',
                'default_model' => env('AI_IMAGE_OPENAI_MODEL', 'gpt-image-1'),
                'models' => [
                    'gpt-image-1' => 'GPT Image 1 (Coming Soon)',
                ],
            ],
        ],
    ],

];
