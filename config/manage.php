<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Nexora Control Center management API
    |--------------------------------------------------------------------------
    |
    | The shared HMAC key for the signed /manage/* channel. It lives ONLY in
    | the deployment environment (MANAGE_API_KEY) — never in the database,
    | never in git. The same value is configured in the Control Center for
    | this deployment; rotate by changing both sides. When unset/empty the
    | management API fails closed with 503.
    |
    */
    'api_key' => env('MANAGE_API_KEY'),

    // Accepted clock skew for X-Nexora-Timestamp, in seconds (±).
    'timestamp_window' => (int) env('MANAGE_API_TIMESTAMP_WINDOW', 300),

    // How long a seen nonce is remembered for replay rejection (seconds).
    'nonce_ttl' => (int) env('MANAGE_API_NONCE_TTL', 600),
];
