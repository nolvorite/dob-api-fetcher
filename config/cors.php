<?php

/*
|--------------------------------------------------------------------------
| Cross-Origin Resource Sharing (CORS)
|--------------------------------------------------------------------------
|
| Allows requests from any origin (including the chrome-extension:// side
| panel) on every path. Laravel's global HandleCors middleware applies this.
|
*/

return [

    'paths' => ['*'],

    'allowed_methods' => ['*'],

    'allowed_origins' => ['*'],

    'allowed_origins_patterns' => [],

    'allowed_headers' => ['*'],

    'exposed_headers' => [],

    'max_age' => 0,

    // Must stay false while allowed_origins is '*'.
    'supports_credentials' => false,

];
