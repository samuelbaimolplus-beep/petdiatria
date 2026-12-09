<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Mailgun, Postmark, AWS and more. This file provides the de facto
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

    'openai' => [
        'key' => env('OPENAI_API_KEY'),
        'voice_model' => env('OPENAI_VOICE_MODEL', 'gpt-4o-mini'),
        'transcription_model' => env('OPENAI_TRANSCRIPTION_MODEL', 'gpt-transcribe'),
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

    'n8n' => [
        'token' => env('N8N_API_TOKEN'),
        'otp_expiration' => 5,
        'otp_max_attempts' => 3,
        'otp_resend_seconds' => 60,
        'session_expiration' => 30,
        'otp_email_enabled' => env('N8N_OTP_EMAIL_ENABLED', false),
        'otp_recipient_restriction_enabled' => env('N8N_OTP_RECIPIENT_RESTRICTION_ENABLED', true),
        'otp_allowed_email' => env('N8N_OTP_ALLOWED_EMAIL'),
        'eventos_cita_activos' => env('N8N_EVENTOS_CITA_ACTIVOS', false),
        'eventos_cita_canal' => env('N8N_EVENTOS_CITA_CANAL'),
        'eventos_cita_propietario' => env('N8N_EVENTOS_CITA_PROPIETARIO'),
        'recepcion_chat_activo' => env('N8N_RECEPCION_CHAT_ACTIVO', false),
        'recepcion_chat_propietario' => env('N8N_RECEPCION_CHAT_PROPIETARIO'),
        'recepcion_chat_canal' => env('N8N_RECEPCION_CHAT_CANAL'),
        'recordatorios_activos' => env('N8N_RECORDATORIOS_ACTIVOS', false),
    ],
];
