<?php
return [
    'enabled' => (bool) env('TELEPHONY_ENABLED', false),
    'discovery_minutes' => 10,
    'country_code' => '98',
    'timezone' => env('TELEPHONY_TIMEZONE', 'Asia/Tehran'),
];
