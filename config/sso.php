<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Single Sign-On (SSO) Configuration
    |--------------------------------------------------------------------------
    |
    | These settings allow your Laravel app to connect to the SSO server.
    | Add the corresponding values in your `.env` file.
    |
    */

    // URL of the SSO server
    'server_url' => env('SSO_SERVER_URL', 'https://sso.example.com'),

    // Client ID assigned to your application by the SSO server
    'client_id' => env('SSO_CLIENT_ID', 'your-client-id'),

    // Client secret assigned to your application by the SSO server
    // (php artisan sso:module-secret sur le serveur SSO). Utilise uniquement
    // cote serveur : il ne doit jamais apparaitre dans une page.
    'client_secret' => env('SSO_CLIENT_SECRET'),

    // Appels serveur a serveur vers le SSO (client_id + client_secret) :
    //  - token_path     : echange du code d'autorisation recu par le navigateur ;
    //  - qr_verify_path : validation d'un QR code ephemere ;
    //  - totp_path      : verification d'un code Google Authenticator ;
    //  - verify_path    : verification d'un jeton d'acces (middleware SsoAuth).
    'token_path' => env('SSO_TOKEN_PATH', '/api/sso/token'),
    'qr_verify_path' => env('SSO_QR_VERIFY_PATH', '/api/sso/qr/verify'),
    'totp_path' => env('SSO_TOTP_PATH', '/api/sso/totp/verify'),
    'verify_path' => env('SSO_VERIFY_PATH', '/api/sso/verify'),
    'verify_timeout' => env('SSO_VERIFY_TIMEOUT', 5),

    // Diagnostic de la connexion SSO. Actif, il trace chaque connexion
    // reussie (host, scheme, id de session) et affiche sur la page de login
    // la raison exacte d'un retour en invite : cookie rejete, session perdue,
    // changement de domaine... A n'activer que le temps d'un diagnostic.
    'debug' => env('SSO_DEBUG', false),

    // Public path (relative to the app's public/ dir) of the Gedivepro logo
    // displayed at the top of the login modals.
    'logo_url' => env('SSO_LOGO_URL', 'images/Gedivepro_logo.png'),

];
