<?php

return [
    'enabled' => (bool) env('CHAT_ENABLED', false),
    'relay_url' => env('CHAT_RELAY_URL'),
    'relay_signing_key' => env('CHAT_RELAY_SIGNING_KEY'),
    'relay_publish_key' => env('CHAT_RELAY_PUBLISH_KEY'),
];
