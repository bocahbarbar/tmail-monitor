<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    */

    /*
    |--------------------------------------------------------------------------
    | Cloud Mail Flare (domain @elnusatour.id)
    |--------------------------------------------------------------------------
    | Satu-satunya email service engine untuk OTP monitor.
    | Menggunakan Cloud Mail Flare Public API v1 via Cloudflare Worker.
    */
    'cloudmailflare' => [
        'base_url' => env('CMF_BASE_URL', 'https://mail.elnusatour.id'),
        'api_key'  => env('CMF_API_KEY', ''),
    ],

];
