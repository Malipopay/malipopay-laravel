<?php

return [
    /*
    |--------------------------------------------------------------------------
    | API Key
    |--------------------------------------------------------------------------
    |
    | Your Malipopay API key. Get yours at https://app.malipopay.co.tz
    | under Settings > API Keys.
    |
    */
    'api_key' => env('MALIPOPAY_API_KEY'),

    /*
    |--------------------------------------------------------------------------
    | Environment
    |--------------------------------------------------------------------------
    |
    | Which Malipopay environment to use. Options: "production" or "uat".
    | Use "uat" for development and testing, "production" for live payments.
    |
    */
    'environment' => env('MALIPOPAY_ENVIRONMENT', 'production'),

    /*
    |--------------------------------------------------------------------------
    | Custom Base URL
    |--------------------------------------------------------------------------
    |
    | Override the base URL entirely. Normally leave null and rely on the
    | environment setting above.
    |
    */
    'base_url' => env('MALIPOPAY_BASE_URL'),

    /*
    |--------------------------------------------------------------------------
    | Request Timeout
    |--------------------------------------------------------------------------
    |
    | In seconds, for every call. Leave it empty: a read then waits 30 seconds
    | and a payment 65, because Malipopay itself gives up after 60.
    |
    */
    'timeout' => env('MALIPOPAY_TIMEOUT'),

    /*
    |--------------------------------------------------------------------------
    | Automatic Retries
    |--------------------------------------------------------------------------
    |
    | How often a read (a list, a search, a status check) is repeated after an
    | error. A payment is always sent once, whatever you set here.
    |
    */
    'retries' => env('MALIPOPAY_RETRIES', 2),

    /*
    |--------------------------------------------------------------------------
    | Webhooks
    |--------------------------------------------------------------------------
    */
    'webhook' => [
        /*
        | The secret used to verify webhook signatures.
        */
        'secret' => env('MALIPOPAY_WEBHOOK_SECRET'),

        /*
        | The URL path where Malipopay will POST webhooks.
        | This maps to a route registered by the service provider.
        */
        'path' => env('MALIPOPAY_WEBHOOK_PATH', 'webhooks/malipopay'),

        /*
        | The HTTP header carrying the webhook signature.
        */
        'signature_header' => 'X-Malipopay-Signature',

        /*
        | Store every webhook received. Useful for debugging and audit.
        */
        'store_events' => env('MALIPOPAY_STORE_WEBHOOKS', true),
    ],

    /*
    |--------------------------------------------------------------------------
    | Models
    |--------------------------------------------------------------------------
    |
    | Change these if you want to use your own models (e.g., for renaming
    | the table or extending the default model).
    |
    */
    'models' => [
        'payment' => \Malipopay\Laravel\Models\MalipopayPayment::class,
    ],

    /*
    |--------------------------------------------------------------------------
    | Routes
    |--------------------------------------------------------------------------
    */
    'routes' => [
        'register' => env('MALIPOPAY_REGISTER_ROUTES', true),
        'middleware' => ['api'],
    ],
];
