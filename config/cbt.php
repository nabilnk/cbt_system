<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Default School
    |--------------------------------------------------------------------------
    |
    | V1 uses a configured school context. Future versions may resolve
    | the school from a verified domain or subdomain.
    |
    */

    'school_code' => env('CBT_SCHOOL_CODE'),

    /*
    |--------------------------------------------------------------------------
    | Authentication
    |--------------------------------------------------------------------------
    */

    'auth' => [
        'max_attempts' => 5,
        'decay_seconds' => 60,
    ],

];