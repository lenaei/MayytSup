<?php

return [
    'registration_open' => (bool) env('REGISTRATION_OPEN', true),
    'terms_version' => '2026-11-26',
    'contact_email' => env('MAYYTSUP_CONTACT_EMAIL'),
    'editor' => [
        'name' => env('MAYYTSUP_EDITOR_NAME'),
        'address' => env('MAYYTSUP_EDITOR_ADDRESS'),
        'publication_director' => env('MAYYTSUP_PUBLICATION_DIRECTOR'),
    ],
    'hosting' => [
        'name' => env('MAYYTSUP_HOST_NAME'),
        'address' => env('MAYYTSUP_HOST_ADDRESS'),
        'phone' => env('MAYYTSUP_HOST_PHONE'),
    ],
];
