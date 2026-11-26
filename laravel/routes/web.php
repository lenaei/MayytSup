<?php

use Illuminate\Support\Facades\Route;
use App\Chat\Realtime;
use App\Http\Controllers\AccountController;
use App\Http\Controllers\Admin\MemberController;
use App\Http\Controllers\CalendarController;
use App\Http\Controllers\ChatController;
use App\Http\Controllers\GuideController;
use App\Http\Controllers\InformationController;
use App\Http\Controllers\PasswordResetController;
use App\Http\Controllers\ProfileBannerController;
use App\Http\Middleware\EnsureAdministrator;
use App\Http\Middleware\EnsureChatEnabled;
use Illuminate\Http\Request;

Route::get('/', [GuideController::class, 'show'])->name('home');
Route::view('/tarifs', 'pricing')->name('pricing');

Route::middleware('guest')->group(function () {
    Route::view('/connexion', 'account', ['mode' => 'login'])->name('login');
    Route::get('/inscription', [AccountController::class, 'showRegistration'])->name('register');
    Route::post('/connexion', [AccountController::class, 'login'])->middleware('throttle:8,1,login:');
    Route::post('/inscription', [AccountController::class, 'register'])->middleware('throttle:5,1,signup:');
    Route::get('/mot-de-passe-oublie', [PasswordResetController::class, 'showRequest'])->name('password.request');
    Route::post('/mot-de-passe-oublie', [PasswordResetController::class, 'send'])->middleware('throttle:5,1,password-mail:')->name('password.email');
    Route::get('/reinitialiser-mot-de-passe/{token}', [PasswordResetController::class, 'showReset'])
        ->where('token', '[0-9a-fA-F]{64}')->name('password.reset');
    Route::post('/reinitialiser-mot-de-passe', [PasswordResetController::class, 'update'])->middleware('throttle:8,1,password-reset:')->name('password.update');
});
Route::middleware('auth')->group(function () {
    Route::get('/suivi', [GuideController::class, 'showTracking'])->name('tracking');
    Route::get('/profil', [AccountController::class, 'showProfile'])->name('profile');
    Route::put('/profil', [AccountController::class, 'updateProfile'])->middleware('throttle:10,1,profile-update:')->name('profile.update');
    Route::delete('/profil', [AccountController::class, 'deleteProfile'])->middleware('throttle:5,1,profile-delete:')->name('profile.delete');
    Route::get('/profil/banniere/{version}', [ProfileBannerController::class, 'show'])->where('version', '[0-9a-f]{32}')->name('profile.banner.show');
    Route::put('/profil/banniere', [ProfileBannerController::class, 'update'])->middleware('throttle:10,1,profile-banner:')->name('profile.banner.update');
    Route::delete('/profil/banniere', [ProfileBannerController::class, 'destroy'])->middleware('throttle:10,1,profile-banner:')->name('profile.banner.destroy');
    Route::get('/profil/logo/{version}', [ProfileBannerController::class, 'showAvatar'])->where('version', '[0-9a-f]{32}')->name('profile.avatar.show');
    Route::put('/profil/logo', [ProfileBannerController::class, 'updateAvatar'])->middleware('throttle:10,1,profile-avatar:')->name('profile.avatar.update');
    Route::delete('/profil/logo', [ProfileBannerController::class, 'destroyAvatar'])->middleware('throttle:10,1,profile-avatar:')->name('profile.avatar.destroy');
    Route::post('/deconnexion', [AccountController::class, 'logout'])->name('logout');
    Route::put('/suivi/{kind}/{item}', [GuideController::class, 'update'])->name('progress.update');

    Route::middleware(EnsureChatEnabled::class)->prefix('tchat')->name('chat.')->group(function () {
        Route::get('/relais', function (Request $request) {
            return response()->json(['url' => Realtime::eventUrl($request->user(), $request->boolean('direct'))]);
        })->name('relay');

        Route::get('/messages', [ChatController::class, 'messages'])->name('messages');
        Route::post('/messages', [ChatController::class, 'send'])->middleware('throttle:45,1,chat-send:')->name('send');
        Route::get('/conversations', [ChatController::class, 'inbox'])->name('inbox');
        Route::get('/conversations/{member}/messages', [ChatController::class, 'messages'])->name('thread');
        Route::post('/conversations/{member}/messages', [ChatController::class, 'send'])->middleware('throttle:45,1,chat-send:')->name('reply');
        Route::delete('/conversations/{member}/messages/{message}', [ChatController::class, 'deleteMessage'])
            ->middleware([EnsureAdministrator::class, 'throttle:45,1,chat-delete:'])->whereNumber('message')->name('delete');
        Route::post('/conversations/{member}/moderation/{action}', [ChatController::class, 'moderate'])
            ->where('action', 'mute|unmute|ban|unban|suspend|unsuspend')
            ->middleware('throttle:30,1,chat-moderate:')->name('moderate');

        Route::prefix('prive')->name('direct.')->group(function () {
            Route::get('/messages', [ChatController::class, 'directMessages'])->name('messages');
            Route::post('/messages', [ChatController::class, 'sendDirect'])->middleware('throttle:45,1,chat-send:')->name('send');

            Route::middleware(EnsureAdministrator::class)->group(function () {
                Route::get('/conversations', [ChatController::class, 'directInbox'])->name('inbox');
                Route::get('/conversations/{member}/messages', [ChatController::class, 'directMessages'])->name('thread');
                Route::post('/conversations/{member}/messages', [ChatController::class, 'sendDirect'])->middleware('throttle:45,1,chat-send:')->name('reply');
                Route::delete('/conversations/{member}/messages/{message}', [ChatController::class, 'deleteDirectMessage'])
                    ->middleware('throttle:45,1,chat-delete:')->whereNumber('message')->name('delete');
            });
        });
    });

    Route::middleware(EnsureAdministrator::class)->prefix('administration/calendrier')->group(function () {
        Route::get('/', [CalendarController::class, 'index'])->name('admin.calendar');
        Route::put('/{step}', [CalendarController::class, 'update'])->name('admin.calendar.update');
        Route::delete('/{step}', [CalendarController::class, 'destroy'])->name('admin.calendar.destroy');
    });

    Route::middleware(EnsureAdministrator::class)->prefix('administration/membres')->name('admin.members.')->group(function () {
        Route::get('/', [MemberController::class, 'index'])->name('index');
        Route::get('/{member}', [MemberController::class, 'edit'])->name('edit');
        Route::get('/{member}/images/{type}/{version}', [ProfileBannerController::class, 'showMemberImage'])
            ->where(['type' => 'avatar|banner', 'version' => '[0-9a-f]{32}'])->name('images.show');

        Route::middleware('throttle:30,1,member-admin:')->group(function () {
            Route::put('/{member}', [MemberController::class, 'update'])->name('update');
            Route::put('/{member}/suspension', [MemberController::class, 'setSuspension'])->name('suspension');
            Route::put('/{member}/tchat', [MemberController::class, 'updateChatAccess'])->middleware(EnsureChatEnabled::class)->name('chat-access');
            Route::delete('/{member}', [MemberController::class, 'destroy'])->name('destroy');
            Route::put('/{member}/images/{type}', [ProfileBannerController::class, 'updateMemberImage'])
                ->where('type', 'avatar|banner')->name('images.update');
            Route::delete('/{member}/images/{type}', [ProfileBannerController::class, 'destroyMemberImage'])
                ->where('type', 'avatar|banner')->name('images.destroy');
        });
    });
});

Route::get('/conditions-utilisation', [InformationController::class, 'show'])->defaults('page', 'conditions')->name('legal.terms');
Route::get('/confidentialite', [InformationController::class, 'show'])->defaults('page', 'confidentialite')->name('legal.privacy');
Route::get('/mentions-legales', [InformationController::class, 'show'])->defaults('page', 'mentions-legales')->name('legal.notices');
Route::get('/informations/{page}', [InformationController::class, 'redirectLegacy'])->name('information');
