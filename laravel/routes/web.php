<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\AccountController;

Route::get('/', function () {
    $steps = json_decode(file_get_contents(resource_path('demarches.json')), true, flags: JSON_THROW_ON_ERROR);
    return view('guide', compact('steps'));
})->name('home');

Route::middleware('guest')->group(function () {
    Route::view('/connexion', 'account', ['mode' => 'login'])->name('login');
    Route::view('/inscription', 'account', ['mode' => 'register'])->name('register');
    Route::post('/connexion', [AccountController::class, 'login'])->middleware('throttle:8,1');
    Route::post('/inscription', [AccountController::class, 'register'])->middleware('throttle:5,1');
});
Route::middleware('auth')->group(function () {
    Route::view('/profil', 'account', ['mode' => 'profile'])->name('profile');
    Route::post('/deconnexion', [AccountController::class, 'logout'])->name('logout');
});
Route::get('/informations/{page}', function (string $page) {
    $pages = json_decode(file_get_contents(resource_path('informations.json')), true, flags: JSON_THROW_ON_ERROR);
    abort_unless(isset($pages[$page]), 404);
    return view('information', ['page' => $pages[$page]]);
})->name('information');
