<?php

declare(strict_types=1);

use App\Http\Controllers\Nova\NovaCarouselSlideImageController;
use App\Http\Controllers\Nova\NovaContentBlockFileController;
use App\Http\Controllers\Nova\NovaELearningImageController;
use App\Http\Controllers\Nova\NovaModuleImageController;
use App\Http\Controllers\Nova\NovaOrganizationLogoController;
use App\Http\Controllers\Nova\NovaShareQrCodeController;
use App\Http\Controllers\Nova\NovaSignInController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| The admin panel's own sign-in
|--------------------------------------------------------------------------
|
| Nova's built-in login form asks for a password, and this application has
| none. These routes replace it with an emailed link dedicated to the panel.
|
| Rate limited like the API's equivalent, and for the same reason: the page
| sends email, and it is reachable by anybody who finds the URL.
*/

Route::redirect('/beheer', '/nova');

Route::middleware('web')->group(function (): void {
    Route::get('/beheer/inloggen', [NovaSignInController::class, 'show'])->name('nova.sign-in');

    Route::post('/beheer/inloggen', [NovaSignInController::class, 'send'])
        ->middleware('throttle:magic-link')
        ->name('nova.sign-in.send');

    /*
    | Where every emailed link lands: the panel's own, an invitation, and one somebody asked for
    | themselves. Opening the link spends nothing; the button on the page it shows does. A mail
    | scanner follows every link in a message before its recipient does, and a link spent by being
    | opened was spent by the scanner. The POST is throttled because it spends a secret somebody
    | can arrive with, over and over, without signing in first.
    */
    Route::get('/beheer/sessie', [NovaSignInController::class, 'confirm'])
        ->name('nova.sign-in.claim');

    Route::post('/beheer/sessie', [NovaSignInController::class, 'claim'])
        ->middleware('throttle:sign-in')
        ->name('nova.sign-in.redeem');

    Route::post('/beheer/afmelden', [NovaSignInController::class, 'signOut'])->name('nova.sign-out');

    /*
    | The panel's own read of a logo, because an <img> on a Nova page carries the session cookie
    | and not a bearer token, which puts the API's logo endpoint out of reach. Guarded by the same
    | two things every Nova page is: a session, and the `viewNova` gate.
    */
    Route::get('/beheer/organisaties/{organization}/logo', [NovaOrganizationLogoController::class, 'show'])
        ->middleware(['auth:web', 'can:viewNova'])
        ->name('nova.organization-logo');

    /*
    | The same arrangement for a module's picture, for the same reason: the panel's <img> has a
    | cookie and no token. A module without one answers that it has none rather than a placeholder.
    */
    Route::get('/beheer/modules/{module}/afbeelding', [NovaModuleImageController::class, 'show'])
        ->middleware(['auth:web', 'can:viewNova'])
        ->name('nova.module-image');

    Route::get('/beheer/e-learnings/{eLearning}/afbeelding', [NovaELearningImageController::class, 'show'])
        ->middleware(['auth:web', 'can:viewNova'])
        ->name('nova.e-learning-image');

    Route::get('/beheer/blokken/{block}/bestand', [NovaContentBlockFileController::class, 'show'])
        ->middleware(['auth:web', 'can:viewNova'])
        ->name('nova.content-block-file');

    Route::get('/beheer/slides/{slide}/afbeelding', [NovaCarouselSlideImageController::class, 'show'])
        ->middleware(['auth:web', 'can:viewNova'])
        ->name('nova.carousel-slide-image');

    /*
    | The QR code a course is shared with by one organization, for the panel's "Delen" dialog: drawn
    | in it and downloaded from it. The platform's alone, which the controller asks again.
    */
    Route::get('/beheer/e-learnings/{eLearning}/delen/{organization}/{module}/qr-code', [NovaShareQrCodeController::class, 'show'])
        ->middleware(['auth:web', 'can:viewNova'])
        ->name('nova.share-qr-code');

    Route::get('/', fn () => redirect()->route('nova.sign-in'));
});
