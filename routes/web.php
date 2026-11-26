<?php

use Illuminate\Support\Facades\Route;
use DevOps213\SSOauthenticated\Http\Controllers\SsoLoginController;
use DevOps213\SSOauthenticated\Http\Controllers\LocalLoginController;

Route::middleware('web')->group(function () {
    Route::get('/sso/login', [SsoLoginController::class, 'login'])->name('sso.login');

    // Desactive : connexion identifiant + mot de passe sans SSO (plus de
    // bouton sur la page de connexion). Decommenter pour la retablir.
    // Route::post('/auth/local/login', [LocalLoginController::class, 'handleLogin'])
    //     ->name('auth.local.login');
    // Route::post('/auth/local/resend', [LocalLoginController::class, 'resendCode'])
    //     ->name('auth.local.resend');
    // Connexion avec Google Authenticator : identifiant + mot de passe + code.
    Route::post('/auth/totp/login', [LocalLoginController::class, 'handleTotpLogin'])
        ->middleware('throttle:10,1')
        ->name('auth.totp.login');
    Route::post('/sso/logout', [SsoLoginController::class, 'logout'])->name('sso.logout');
    Route::get('/sso/logout', [SsoLoginController::class, 'loggedOut'])->name('sso.logged-out');
    Route::get('/auth/sso/callback', [SsoLoginController::class, 'callback'])->name('sso.callback');
    Route::get('/profile', [SsoLoginController::class, 'profile'])->name('profile');
    Route::get('/auth/authentication', [SsoLoginController::class, 'authentication'])
        ->name('auth.sso.authentication');
    // Desactive : connexion par badge QR code (plus de bouton sur la page de
    // connexion). Decommenter pour la retablir.
    // // Connexion par QR code : POST uniquement, donc jeton CSRF exige. Le
    // // contenu du QR ne passe plus jamais dans une URL.
    // Route::post('/auth/qr-authentication', [SsoLoginController::class, 'qrAuthentication'])
    //     ->middleware('throttle:10,1')
    //     ->name('auth.qr.authentication');
    // // Verification de l'appareil (code recu par e-mail) + renvoi du code.
    // Route::get('/auth/qr-verify', [SsoLoginController::class, 'qrVerifyForm'])
    //     ->name('auth.qr.verify.form');
    // Route::post('/auth/qr-verify', [SsoLoginController::class, 'qrVerify'])
    //     ->middleware('throttle:10,1')
    //     ->name('auth.qr.authentication.verify');
    // Route::post('/auth/qr/resend', [SsoLoginController::class, 'qrResendCode'])
    //     ->middleware('throttle:3,1')
    //     ->name('auth.qr.resend');


});
