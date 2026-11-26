<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class InformationController
{
    private const ROUTES = [
        'conditions' => 'legal.terms',
        'confidentialite' => 'legal.privacy',
        'mentions-legales' => 'legal.notices',
    ];

    public function show(string $page): View
    {
        $pages = json_decode(file_get_contents(resource_path('informations.json')), true, flags: JSON_THROW_ON_ERROR);
        abort_unless(isset($pages[$page]), 404);

        $contactEmail = filter_var(config('mayytsup.contact_email'), FILTER_VALIDATE_EMAIL);

        return view('information', [
            'page' => $pages[$page],
            'pageKey' => $page,
            'termsVersion' => config('mayytsup.terms_version'),
            'contactEmail' => $contactEmail,
            'editor' => config('mayytsup.editor'),
            'hosting' => config('mayytsup.hosting'),
            'sessionLifetime' => (int) config('session.lifetime'),
        ]);
    }

    public function redirectLegacy(string $page): RedirectResponse
    {
        abort_unless(isset(self::ROUTES[$page]), 404);

        return redirect()->route(self::ROUTES[$page], status: 301);
    }
}
