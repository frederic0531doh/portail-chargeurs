<?php

use App\Http\Middleware\Admin\ProtectStaffTwoFactor;
use Laravel\Fortify\Features;

/*
| Traitements d'authentification du web (portail et administration). Les pages (GET) appartiennent à
| portail-web et portail-admin : 'views' => false. Passkeys volontairement désactivées.
*/

return [

    'guard' => 'web',
    'passwords' => 'users',
    'username' => 'email',
    'email' => 'email',
    'lowercase_usernames' => true,
    'home' => '/espace',
    'prefix' => '',
    'domain' => null,
    'middleware' => ['web', 'throttle:fortify', ProtectStaffTwoFactor::class],

    'limiters' => [
        'login' => 'login',
        'two-factor' => 'two-factor',
        'passkeys' => null,
    ],

    'views' => false,

    'paths' => [
        'login' => '/connexion',
        'logout' => '/deconnexion',
        'register' => '/inscription',
        'password' => [
            'email' => '/mot-de-passe-oublie',
            'update' => '/reinitialiser-mot-de-passe',
            'confirm' => '/confirmer-mot-de-passe',
            'confirmation' => '/confirmer-mot-de-passe/statut',
        ],
        'verification' => [
            'verify' => '/verification-email/{id}/{hash}',
            'send' => '/verification-email/renvoi',
        ],
        'user-profile-information' => ['update' => '/compte/profil'],
        'user-password' => ['update' => '/compte/mot-de-passe'],
        'two-factor' => [
            'login' => '/double-authentification',
            'enable' => '/compte/double-authentification',
            'confirm' => '/compte/double-authentification/confirmation',
            'disable' => '/compte/double-authentification',
            'qr-code' => '/compte/double-authentification/qr-code',
            'secret-key' => '/compte/double-authentification/cle',
            'recovery-codes' => '/compte/double-authentification/codes-de-secours',
        ],
    ],

    'redirects' => [
        'register' => '/verification-email',
        'email-verification' => '/espace',
        'password-reset' => '/connexion',
        'logout' => '/',
    ],

    'features' => [
        Features::registration(),
        Features::resetPasswords(),
        Features::emailVerification(),
        Features::updateProfileInformation(),
        Features::updatePasswords(),
        Features::twoFactorAuthentication(['confirm' => true, 'confirmPassword' => true]),
    ],

];
